<?php

namespace App\Livewire;

use App\Auth\AuthMode;
use App\Livewire\Concerns\ReportsFailures;
use App\Livewire\Concerns\Toasts;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Your account')]
class Account extends Component
{
    use ReportsFailures, Toasts;

    public string $name = '';

    public bool $followsAlerts = true;

    public string $theme = 'light';

    public string $currentPassword = '';

    public string $password = '';

    public string $passwordConfirmation = '';

    public string $code = '';

    /** Only the server may set this: showing recovery codes needs a confirmed password. */
    #[Locked]
    public bool $showRecovery = false;

    public function mount(): void
    {
        $user = auth()->user();
        $this->name = $user->name;
        $this->followsAlerts = (bool) ($user->follows_alerts ?? true);
        $this->theme = User::themeFor($user);
    }

    /** Saved as soon as it is picked, and the page switches without a reload. */
    public function updatedTheme(): void
    {
        $this->validate(['theme' => ['required', Rule::in(array_keys(User::THEMES))]]);
        auth()->user()->update(['theme' => $this->theme]);
        $this->js('document.documentElement.dataset.theme = '.json_encode($this->theme));
    }

    public function saveProfile(): void
    {
        $this->validate(['name' => 'required|string|max:120']);
        auth()->user()->update(['name' => trim($this->name), 'follows_alerts' => $this->followsAlerts]);
        $this->toast('Saved.');
    }

    public function savePassword(): void
    {
        abort_if(AuthMode::ldap(), 403);
        $this->validate([
            'currentPassword' => 'required|current_password:web',
            'password' => ['required', Password::default(), 'same:passwordConfirmation'],
        ], [
            'currentPassword.current_password' => 'That is not your current password.',
            'password.same' => 'The two new passwords do not match.',
        ]);

        auth()->user()->forceFill(['password' => Hash::make($this->password), 'password_change_required' => false])->save();
        $this->reset('currentPassword', 'password', 'passwordConfirmation');
        $this->toast('Password changed.');
    }

    /** Changing sign-in security needs a password confirmed in the last few hours. */
    private function confirmed(): bool
    {
        $confirmedAt = session('auth.password_confirmed_at', 0);

        if (time() - $confirmedAt < config('auth.password_timeout', 10800)) {
            return true;
        }

        redirect()->setIntendedUrl(route('account'));
        $this->redirectRoute('password.confirm');

        return false;
    }

    public function enableTwoFactor(EnableTwoFactorAuthentication $enable): void
    {
        if ($this->confirmed()) {
            $enable(auth()->user());
            $this->reset('code');
        }
    }

    public function confirmTwoFactor(ConfirmTwoFactorAuthentication $confirm): void
    {
        $this->validate(['code' => 'required|digits:6'], ['code.digits' => 'Enter the six digits shown in your app.']);

        try {
            $confirm(auth()->user(), $this->code);
        } catch (ValidationException) {
            $this->addError('code', 'That code did not match. Check the time on your phone and try the newest code.');

            return;
        }

        $this->reset('code');
        $this->showRecovery = true;
    }

    public function disableTwoFactor(DisableTwoFactorAuthentication $disable): void
    {
        if ($this->confirmed()) {
            $disable(auth()->user());
            $this->showRecovery = false;
        }
    }

    public function newRecoveryCodes(GenerateNewRecoveryCodes $generate): void
    {
        if ($this->confirmed()) {
            $generate(auth()->user());
            $this->showRecovery = true;
        }
    }

    public function signOut()
    {
        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();

        return $this->redirectRoute('login');
    }

    public function render()
    {
        return view('livewire.account', ['user' => auth()->user()->fresh()]);
    }
}
