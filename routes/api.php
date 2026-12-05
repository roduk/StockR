<?php

use App\Http\Controllers\MaintainDc\ItemController;
use App\Http\Controllers\MaintainDc\MovementController;
use App\Http\Controllers\MaintainDc\StatusController;
use App\Http\Middleware\AuthenticateMaintainDc;
use Illuminate\Support\Facades\Route;

// The link MaintainDC syncs parts and stock through. One shared key; see config/maintaindc.php.
Route::prefix('maintaindc/v1')->middleware([AuthenticateMaintainDc::class, 'throttle:240,1'])->group(function () {
    Route::get('status', StatusController::class);
    Route::get('items', [ItemController::class, 'index']);
    Route::post('items', [ItemController::class, 'store']);
    Route::patch('items/{item}', [ItemController::class, 'update']);
    Route::get('movements', [MovementController::class, 'index']);
    Route::post('movements', [MovementController::class, 'store']);
});
