<?php

namespace App\Livewire;

use App\Auth\AuthMode;
use App\Enums\Role;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Models\Invitation;
use App\Models\Movement;
use App\Models\NetworkMovement;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Throwable;

/** One person's account, everything an admin can do to it, and what they did. */
#[Layout('layouts.app')]
class UserProfile extends Component
{
    use ReportsFailures, Toasts;

    public User $user;

    public bool $showDetails = false;

    public array $details = ['name' => '', 'email' => ''];

    public bool $showSites = false;

    public array $access = ['all_sites' => false, 'sites' => []];

    public function mount(User $user): void
    {
        $this->authorize('manage');
        $this->user = $user;
    }

    public function isSelf(): bool
    {
        return $this->user->is(auth()->user());
    }

    public function openDetails(): void
    {
        $this->details = ['name' => $this->user->name, 'email' => $this->user->email];
        $this->resetValidation();
        $this->showDetails = true;
    }

    public function saveDetails(): void
    {
        $this->authorize('manage');
        $this->details['email'] = Str::lower(trim($this->details['email']));
        $this->details['name'] = trim($this->details['name']);

        $data = $this->validate([
            'details.name' => 'required|string|max:120',
            'details.email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($this->user->id)],
        ], ['details.email.unique' => 'Someone else already uses this email.'], ['details.name' => 'name', 'details.email' => 'email'])['details'];

        $this->user->update($data);
        $this->showDetails = false;
        $this->toast('Details saved.');
    }

    public function setRole(string $role): void
    {
        $this->guardOthers();
        $this->user->update(['role' => Role::from($role)]);
        $this->toast("{$this->user->name} is now ".$this->user->role->label().'.');
    }

    public function openSites(): void
    {
        $this->access = ['all_sites' => $this->user->all_sites, 'sites' => $this->user->sites()->pluck('sites.id')->map(fn ($id) => (string) $id)->all()];
        $this->resetValidation();
        $this->showSites = true;
    }

    public function saveSites(): void
    {
        $this->authorize('manage');
        $data = $this->validate([
            'access.all_sites' => 'boolean',
            'access.sites' => 'required_unless:access.all_sites,true|array',
            'access.sites.*' => 'exists:sites,id',
        ], ['access.sites.required_unless' => 'Choose at least one site, or give access to all sites.'], ['access.sites' => 'sites'])['access'];

        $this->user->update(['all_sites' => (bool) $data['all_sites']]);
        $this->user->sites()->sync($data['all_sites'] ? [] : $data['sites']);
        $this->user->unsetRelation('sites');

        $this->showSites = false;
        $this->toast("Site access updated for {$this->user->name}.");
    }

    public function toggleAlerts(): void
    {
        $this->authorize('manage');
        $this->user->update(['follows_alerts' => ! $this->followsAlerts()]);
        $this->toast($this->followsAlerts()
            ? "{$this->user->name} gets out of stock alerts and daily summaries again."
            : "{$this->user->name} no longer gets out of stock alerts or daily summaries.");
    }

    public function followsAlerts(): bool
    {
        return (bool) ($this->user->follows_alerts ?? true);
    }

    public function sendPasswordReset(): void
    {
        $this->guardLocalAccounts();

        try {
            $status = Password::broker()->sendResetLink(['email' => $this->user->email]);
        } catch (Throwable $e) {
            report($e);
            $this->toast("The reset email to {$this->user->email} could not be sent: ".Str::limit(trim(strtok($e->getMessage(), "\n")) ?: class_basename($e), 160).' Fix the mail settings, then try again.', 'error');

            return;
        }

        $status === Password::RESET_LINK_SENT
            ? $this->toast("Password reset link sent to {$this->user->email}.")
            : $this->toast($status === Password::RESET_THROTTLED ? 'A reset link was sent moments ago. Wait a minute before sending another.' : __($status), 'error');
    }

    public function togglePasswordChange(): void
    {
        $this->guardOthers();
        $this->guardLocalAccounts();
        $this->user->update(['password_change_required' => ! $this->user->password_change_required]);
        $this->toast($this->user->password_change_required
            ? "{$this->user->name} must choose a new password next time they sign in."
            : "{$this->user->name} no longer has to change their password.");
    }

    public function resetTwoFactor(): void
    {
        $this->guardLocalAccounts();
        $this->user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        $this->toast("Two-factor sign-in is reset for {$this->user->name}. They sign in with their password alone until they set it up again on Account.");
    }

    public function toggleActive(): void
    {
        $this->guardOthers();
        $this->user->update(['deactivated_at' => $this->user->isActive() ? now() : null]);
        $this->toast($this->user->name.($this->user->isActive() ? ' can sign in again.' : ' is deactivated and signed out.'));
    }

    public function deleteUser()
    {
        $this->guardOthers();
        $name = $this->user->name;
        $this->user->delete();
        $this->toast("{$name} is deleted. Their name stays on everything they did.");

        return $this->redirectRoute('users');
    }

    /** Admins cannot demote, deactivate or delete themselves, so there is always an admin. */
    private function guardOthers(): void
    {
        $this->authorize('manage');
        abort_if($this->isSelf(), 403, 'You cannot do that to your own account.');
    }

    private function guardLocalAccounts(): void
    {
        $this->authorize('manage');
        abort_if(AuthMode::ldap(), 403, 'Passwords and two-factor sign-in are managed by the directory.');
    }

    #[Computed]
    public function sites()
    {
        return Site::orderBy('id')->get();
    }

    /** The latest stock and cable or optic changes this person made, newest first. */
    #[Computed]
    public function activity()
    {
        $stock = Movement::with(['item', 'site'])->where('user_id', $this->user->id)->latest('created_at')->latest('id')->limit(30)->get()
            ->map(fn (Movement $movement) => [
                'key' => 'stock-'.$movement->id,
                'at' => $movement->created_at,
                'type' => $movement->type,
                'what' => $movement->item?->name ?? 'Deleted item',
                'url' => $movement->item ? route('items.show', $movement->item) : null,
                'where' => $movement->whereLabel(),
                'site' => $movement->site?->name,
                'quantity' => $movement->displayQuantity(),
                'reference' => collect([$movement->reference, $movement->note])->filter()->join(' · '),
            ]);

        $network = NetworkMovement::with(['part', 'site'])->where('user_id', $this->user->id)->latest('created_at')->latest('id')->limit(30)->get()
            ->map(fn (NetworkMovement $movement) => [
                'key' => 'network-'.$movement->id,
                'at' => $movement->created_at,
                'type' => $movement->type,
                'what' => $movement->part?->label() ?? 'Deleted cable or optic',
                'url' => null,
                'where' => $movement->shelf_label,
                'site' => $movement->site?->name,
                'quantity' => $movement->signedQuantity(),
                'reference' => collect([$movement->reference, $movement->note])->filter()->join(' · '),
            ]);

        return $stock->concat($network)->sortByDesc('at')->take(30)->values();
    }

    #[Computed]
    public function counts(): array
    {
        return [
            'stock' => Movement::where('user_id', $this->user->id)->count(),
            'network' => NetworkMovement::where('user_id', $this->user->id)->count(),
        ];
    }

    public function lastActive(): string
    {
        $at = $this->user->last_active_at;

        return match (true) {
            ! $at => 'Never',
            $at->gt(now()->subMinutes(2)) => 'Now',
            default => $at->diffForHumans().' · '.$at->format('j M Y H:i'),
        };
    }

    public function render()
    {
        return view('livewire.user-profile', [
            'ldap' => AuthMode::ldap(),
            'inviter' => Invitation::where('email', $this->user->email)->whereNotNull('accepted_at')->latest('accepted_at')->first(),
        ])->title($this->user->name);
    }
}
