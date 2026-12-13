<?php

use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\MovementController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\SiteController;
use App\Http\Controllers\Api\StatusController;
use App\Http\Controllers\Api\TagController;
use App\Http\Middleware\ApiKeyAllows;
use App\Http\Middleware\AuthenticateApiKey;
use Illuminate\Support\Facades\Route;

// Keys and their permissions are made by admins on the API keys page. See docs/api.md.
Route::prefix('v1')->middleware([AuthenticateApiKey::class, 'throttle:api'])->group(function () {
    $allows = fn (string $permission) => ApiKeyAllows::class.':'.$permission;

    Route::get('status', StatusController::class);

    Route::get('sites', SiteController::class)->middleware($allows('sites:read'));

    Route::get('items', [ItemController::class, 'index'])->middleware($allows('items:read'));
    Route::get('items/{item}', [ItemController::class, 'show'])->middleware($allows('items:read'));
    Route::post('items', [ItemController::class, 'store'])->middleware($allows('items:write'));
    Route::patch('items/{item}', [ItemController::class, 'update'])->middleware($allows('items:write'));
    Route::get('tags', TagController::class)->middleware($allows('items:read'));

    Route::get('movements', [MovementController::class, 'index'])->middleware($allows('movements:read'));
    Route::post('movements', [MovementController::class, 'store'])->middleware($allows('movements:write'));

    Route::get('reservations', [ReservationController::class, 'index'])->middleware($allows('reservations:read'));
    Route::post('reservations', [ReservationController::class, 'store'])->middleware($allows('reservations:write'));
    Route::delete('reservations/{reservation}', [ReservationController::class, 'destroy'])->middleware($allows('reservations:write'));
});
