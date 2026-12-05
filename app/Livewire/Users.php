<?php

namespace App\Livewire;

use App\Enums\Role;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Mail\InviteMail;
use App\Models\Invitation;
use App\Models\Site;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('layouts.app')]
#[Title('Users')]
class Users extends Component
{
    use ReportsFailures, Toasts;

    public bool $showInvite = false;

    public bool $showSites = false;

    public array $invite = ['name' => '', 'email' => '', 'role' => 'staff', 'all_sites' => false, 'sites' => []];

    public ?int $editing = null;

    public array $access = ['all_sites' => false, 'sites' => []];

    #[Computed]
    public function sites()
    {
        return Site::orderBy('id')->get();
    }

    public function openInvite(): void
    {
        $this->invite = ['name' => '', 'email' => '', 'role' => 'staff', 'all_sites' => false, 'sites' => [(string) auth()->user()->workingSite()?->id]];
        $this->resetValidation();
        $this->showInvite = true;
    }

    public function sendInvite(): void
    {
        $this->invite['email'] = Str::lower(trim($this->invite['email']));

        $data = $this->validate([
            'invite.name' => 'nullable|string|max:120',
            'invite.email' => ['required', 'email', Rule::unique('users', 'email')],
            'invite.role' => ['required', Rule::enum(Role::class)],
            'invite.all_sites' => 'boolean',
            'invite.sites' => 'required_unless:invite.all_sites,true|array',
            'invite.sites.*' => 'exists:sites,id',
        ], [
            'invite.email.unique' => 'This person already has an account.',
            'invite.sites.required_unless' => 'Choose at least one site, or give access to all sites.',
        ])['invite'];

        Invitation::where('email', $data['email'])->whereNull('accepted_at')->delete();

        $token = Str::random(48);
        $invitation = Invitation::create([
            'email' => $data['email'],
            'name' => $data['name'] ?: null,
            'role' => $data['role'],
            'all_sites' => (bool) $data['all_sites'],
            'site_ids' => $data['all_sites'] ? [] : array_map('intval', $data['sites']),
            'token' => hash('sha256', $token),
            'invited_by' => auth()->id(),
            'invited_by_name' => auth()->user()->name,
            'expires_at' => now()->addDays(Settings::get('invite_days')),
        ]);

        $this->showInvite = false;

        if ($this->mailInvite($invitation, $token)) {
            $this->toast("Invite sent to {$invitation->email}. It expires on ".$invitation->expires_at->format('j F').'.');
        }
    }

    public function resend(int $invitationId): void
    {
        $invitation = Invitation::whereNull('accepted_at')->findOrFail($invitationId);
        $token = Str::random(48);
        $invitation->update(['token' => hash('sha256', $token), 'expires_at' => now()->addDays(Settings::get('invite_days'))]);

        if ($this->mailInvite($invitation, $token)) {
            $this->toast("Invite sent again to {$invitation->email}.");
        }
    }

    /** Sends the invite email; on a mail fault the invite is kept and the reason shown. */
    private function mailInvite(Invitation $invitation, string $token): bool
    {
        try {
            Mail::to($invitation->email)->send(new InviteMail($invitation->load('inviter'), $token));

            return true;
        } catch (Throwable $e) {
            report($e);
            $reason = Str::limit(trim(strtok($e->getMessage(), "\n")) ?: class_basename($e), 160);
            $this->toast("The invite for {$invitation->email} is saved, but the email could not be sent: {$reason} Fix the mail settings, then press Resend.", 'error');

            return false;
        }
    }

    public function cancelInvite(int $invitationId): void
    {
        Invitation::whereNull('accepted_at')->findOrFail($invitationId)->delete();
        $this->toast('Invite cancelled. The link no longer works.');
    }

    public function setRole(int $userId, string $role): void
    {
        $user = $this->editable($userId);
        $user->update(['role' => Role::from($role)]);
        $this->toast("{$user->name} is now ".Role::from($role)->label().'.');
    }

    public function toggleActive(int $userId): void
    {
        $user = $this->editable($userId);
        $user->update(['deactivated_at' => $user->isActive() ? now() : null]);
        $this->toast($user->name.($user->isActive() ? ' can sign in again.' : ' is deactivated and signed out.'));
    }

    public function openSites(int $userId): void
    {
        $user = User::findOrFail($userId);
        $this->editing = $user->id;
        $this->access = ['all_sites' => $user->all_sites, 'sites' => $user->sites()->pluck('sites.id')->map(fn ($id) => (string) $id)->all()];
        $this->resetValidation();
        $this->showSites = true;
    }

    public function saveSites(): void
    {
        $user = User::findOrFail($this->editing);
        $data = $this->validate([
            'access.all_sites' => 'boolean',
            'access.sites' => 'required_unless:access.all_sites,true|array',
            'access.sites.*' => 'exists:sites,id',
        ], ['access.sites.required_unless' => 'Choose at least one site, or give access to all sites.'])['access'];

        $user->update(['all_sites' => (bool) $data['all_sites']]);
        $user->sites()->sync($data['all_sites'] ? [] : $data['sites']);

        $this->showSites = false;
        $this->toast("Site access updated for {$user->name}.");
    }

    /** Admins cannot demote or deactivate themselves, so a site always keeps one admin. */
    private function editable(int $userId): User
    {
        abort_if($userId === auth()->id(), 403, 'You cannot change your own role or status.');

        return User::findOrFail($userId);
    }

    public function lastActive(?User $user): string
    {
        if (! $user?->last_active_at) {
            return 'Never';
        }

        return match (true) {
            $user->last_active_at->gt(now()->subMinutes(2)) => 'Now',
            $user->last_active_at->isYesterday() => 'Yesterday',
            default => $user->last_active_at->diffForHumans(),
        };
    }

    protected function validationAttributes(): array
    {
        return [
            'invite.name' => 'name',
            'invite.email' => 'email',
            'invite.role' => 'role',
            'invite.sites' => 'sites',
            'access.sites' => 'sites',
        ];
    }

    public function render()
    {
        $users = User::with('sites')->orderByRaw('deactivated_at is not null')->orderByRaw("case role when 'admin' then 0 when 'staff' then 1 else 2 end")->orderBy('name')->get();
        $invitations = Invitation::whereNull('accepted_at')->orderBy('created_at')->get();

        return view('livewire.users', [
            'users' => $users,
            'invitations' => $invitations,
            'activeCount' => $users->filter->isActive()->count(),
        ]);
    }
}
