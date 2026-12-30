<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Auth\AuthMode;
use App\Auth\DirectorySignIn;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Sent or not, the screen reads the same, so the form cannot be used
        // to find out which addresses have accounts.
        $sent = fn () => new class implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
        {
            public function toResponse($request)
            {
                return back()->with(['status' => 'sent', 'sent_to' => $request->input('email')]);
            }
        };

        $this->app->singleton(SuccessfulPasswordResetLinkRequestResponse::class, $sent);
        $this->app->singleton(FailedPasswordResetLinkRequestResponse::class, $sent);
    }

    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        // STOCKR_AUTH picks who checks passwords: StockR, or the directory.
        Fortify::authenticateUsing(fn (Request $request) => AuthMode::ldap()
            ? app(DirectorySignIn::class)($request)
            : $this->localUser($request));
        Fortify::confirmPasswordsUsing(fn (User $user, ?string $password) => AuthMode::ldap()
            ? app(DirectorySignIn::class)->confirm($user, $password)
            : $password !== null && Hash::check($password, $user->password));

        Fortify::loginView(fn () => view('auth.sign-in'));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot-password'));
        Fortify::resetPasswordView(fn ($request) => view('auth.reset-password', ['request' => $request]));
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor'));
        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));

        RateLimiter::for('login', function (Request $request) {
            $account = Str::transliterate(Str::lower((string) $request->input(Fortify::username())));

            // The second limit holds even if the address is forged in a forwarded header.
            return [
                Limit::perMinute(5)->by($account.'|'.$request->ip()),
                Limit::perMinute(20)->by('account|'.$account),
            ];
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }

    private function localUser(Request $request): ?User
    {
        $user = User::where('email', Str::lower(trim((string) $request->input('email'))))->first();

        return $user && Hash::check((string) $request->input('password'), $user->password) ? $user : null;
    }
}
