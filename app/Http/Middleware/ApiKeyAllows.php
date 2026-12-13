<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Refuses the request unless its key is allowed the named permission. Runs after AuthenticateApiKey. */
class ApiKeyAllows
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $key = $request->attributes->get('apiKey');

        if (! $key instanceof ApiKey || ! $key->allows($permission)) {
            return response()->json([
                'message' => 'This key is not allowed to '.lcfirst(ApiKey::PERMISSIONS[$permission] ?? $permission).'. An admin can change that on the API keys page.',
                'permission' => $permission,
            ], 403);
        }

        return $next($request);
    }
}
