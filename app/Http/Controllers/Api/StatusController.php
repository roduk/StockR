<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Movement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Checks a key: which StockR it reached, what the key may do, and where the movement feed is up to. */
class StatusController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $key = $request->attributes->get('apiKey');

        return response()->json([
            'version' => config('stockr.version'),
            'key' => [
                'name' => $key->name,
                'permissions' => collect(ApiKey::PERMISSIONS)->keys()->mapWithKeys(fn ($permission) => [$permission => $key->allows($permission)]),
            ],
            'latestMovementId' => $key->allows('movements.read') ? (int) Movement::max('id') : null,
        ]);
    }
}
