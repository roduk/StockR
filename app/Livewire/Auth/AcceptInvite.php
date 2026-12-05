<?php

namespace App\Livewire\Auth;

use App\Auth\AuthMode;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.auth')]
#[Title('Accept your invite')]
class AcceptInvite extends Component
{
    #[Locked]
    public ?int $invitationId = null;

    public string $name = '';

    public string $password = '';

    public function mount(string $token): void
    {
        // With directory sign-in, signing in is what accepts an invite.
        if (AuthMode::ldap()) {
            $this->redirectRoute('login');

            return;
        }

        $invitation = Invitation::where('token', hash('sha256', $token))->first();

        if ($invitation?->isOpen()) {
            $this->invitationId = $invitation->id;
            $this->name = (string) $invitation->name;
        }
    }

    public function accept()
    {
        $invitation = Invitation::findOrFail($this->invitationId);
        abort_unless($invitation->isOpen(), 410);

        $this->validate([
            'name' => 'required|string|max:120',
            'password' => ['required', Password::default()],
        ]);

        $user = DB::transaction(function () use ($invitation) {
            $user = User::create([
                'name' => trim($this->name),
                'email' => $invitation->email,
                'password' => $this->password,
                'role' => $invitation->role,
                'all_sites' => $invitation->all_sites,
                'email_verified_at' => now(),
            ]);
            $user->sites()->sync($invitation->site_ids ?? []);
            $user->forceFill(['current_site_id' => $user->accessibleSites()->first()?->id])->save();
            $invitation->update(['accepted_at' => now()]);

            return $user;
        });

        Auth::login($user);
        session()->regenerate();

        return $this->redirectRoute('dashboard');
    }

    public function render()
    {
        return view('livewire.auth.accept-invite', [
            'invitation' => $this->invitationId ? Invitation::find($this->invitationId) : null,
        ]);
    }
}
