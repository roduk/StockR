<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets MaintainDC in with the shared key from STOCKR_MAINTAINDC_KEY, and signs
 * the request in as the StockR user named in STOCKR_MAINTAINDC_USER so every
 * movement it makes still has an author.
 */
class AuthenticateMaintainDc
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) config('maintaindc.key');

        if ($key === '') {
            return response()->json(['message' => 'The MaintainDC link is turned off. Set STOCKR_MAINTAINDC_KEY in StockR to turn it on.'], 503);
        }

        if (! hash_equals($key, (string) $request->bearerToken())) {
            return response()->json(['message' => 'The API key does not match the one set in StockR.'], 401);
        }

        $user = User::where('email', config('maintaindc.user'))->whereNull('deactivated_at')->first();

        if (! $user) {
            return response()->json(['message' => 'Set STOCKR_MAINTAINDC_USER in StockR to the email of an active user. Stock changes from MaintainDC are recorded under that person.'], 503);
        }

        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
