<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request in with a key an admin made on the API keys page, sent as a
 * bearer token. The key is kept on the request for the permission check and
 * for recording who made a change.
 */
class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = ApiKey::findBySecret((string) $request->bearerToken());

        if (! $key) {
            return response()->json(['message' => 'Send a StockR API key as a bearer token. An admin can make one on the API keys page.'], 401);
        }

        $key->markUsed();
        $request->attributes->set('apiKey', $key);

        return $next($request);
    }
}
