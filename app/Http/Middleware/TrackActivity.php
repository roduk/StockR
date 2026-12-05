<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out deactivated accounts, holds a user on the account page until a
 * generated password is changed, and records "last active" at most once a minute.
 */
class TrackActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'This account has been deactivated. Ask an admin to restore it.']);
        }

        // A generated first password must be replaced before anything else.
        if ($user?->password_change_required && ! $request->routeIs('account', 'logout') && ! $request->is('livewire*')) {
            return redirect()->route('account');
        }

        if ($user && (! $user->last_active_at || $user->last_active_at->lt(now()->subMinute()))) {
            $user->forceFill(['last_active_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
