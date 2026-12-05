<?php

namespace App\Auth;

use App\Enums\Role;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LdapRecord\Container;
use LdapRecord\Models\Entry;
use Throwable;

/**
 * Sign-in against the directory when STOCKR_AUTH=ldap. The person is found by
 * their login name (or email), their password is checked by binding as
 * them, and they are matched to a StockR account by email. Roles and sites
 * stay in StockR.
 */
class DirectorySignIn
{
    public function __invoke(Request $request): ?User
    {
        $login = trim((string) $request->input('email'));
        $password = (string) $request->input('password');

        if ($login === '' || $password === '') {
            return null;
        }

        try {
            $entry = $this->find($login);

            if (! $entry || ! Container::getDefaultConnection()->auth()->attempt($entry->getDn(), $password)) {
                return null;
            }
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['email' => 'The directory could not be reached. Try again in a minute, or tell an admin.']);
        }

        $email = Str::lower((string) $entry->getFirstAttribute(config('stockr.ldap.email_attribute')));
        $name = (string) ($entry->getFirstAttribute(config('stockr.ldap.name_attribute')) ?: $login);

        if ($email === '') {
            throw ValidationException::withMessages(['email' => 'Your directory account has no email address, so StockR cannot match it to an account. Ask an admin.']);
        }

        $user = User::where('email', $email)->first() ?? $this->createFromInvitation($email, $name) ?? $this->createByDefault($email, $name);

        if (! $user) {
            throw ValidationException::withMessages(['email' => "Your directory sign-in worked, but StockR has no account for {$email}. Ask an admin to invite you."]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages(['email' => 'This StockR account is switched off. Ask an admin.']);
        }

        if ($user->name !== $name) {
            $user->forceFill(['name' => $name])->save();
        }

        return $user;
    }

    /** Password confirmation before changing sign-in security, checked against the directory too. */
    public function confirm(User $user, ?string $password): bool
    {
        try {
            $entry = $this->find($user->email);

            return $entry && $password !== null && $password !== '' && Container::getDefaultConnection()->auth()->attempt($entry->getDn(), $password);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Typed with an @ it is an email address, otherwise a login name. */
    private function find(string $login): ?Entry
    {
        $attribute = str_contains($login, '@') ? config('stockr.ldap.email_attribute') : config('stockr.ldap.login_attribute');
        $query = Entry::query()->where($attribute, '=', $login);

        if ($filter = config('stockr.ldap.filter')) {
            $query->rawFilter($filter);
        }

        return $query->first();
    }

    /** An open invite becomes the account, with the role and sites the admin chose. */
    private function createFromInvitation(string $email, string $name): ?User
    {
        $invitation = Invitation::where('email', $email)->whereNull('accepted_at')->latest()->first();

        if (! $invitation?->isOpen()) {
            return null;
        }

        return DB::transaction(function () use ($invitation, $email, $name) {
            $user = $this->newUser($email, $name, $invitation->role, $invitation->all_sites);
            $user->sites()->sync($invitation->site_ids ?? []);
            $user->forceFill(['current_site_id' => $user->accessibleSites()->first()?->id])->save();
            $invitation->update(['accepted_at' => now()]);

            return $user;
        });
    }

    private function createByDefault(string $email, string $name): ?User
    {
        if (! config('stockr.ldap.auto_create')) {
            return null;
        }

        return $this->newUser($email, $name, Role::tryFrom(config('stockr.ldap.default_role')) ?? Role::Staff, false);
    }

    private function newUser(string $email, string $name, Role|string $role, bool $allSites): User
    {
        // The directory checks passwords; this one is never used.
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => Str::password(40),
            'role' => $role,
            'all_sites' => $allSites,
            'email_verified_at' => now(),
        ]);
    }
}
