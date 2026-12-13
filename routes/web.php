<?php

use App\Http\Controllers\ExportController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\MailPreviewController;
use App\Livewire;
use App\Models\Item;
use Illuminate\Support\Facades\Route;

Route::livewire('/invite/{token}', Livewire\Auth\AcceptInvite::class)->middleware('guest')->name('invite.accept');

Route::middleware('auth')->group(function () {
    Route::livewire('/', Livewire\Dashboard::class)->name('dashboard');

    Route::livewire('/items', Livewire\Items\Index::class)->name('items.index');
    Route::livewire('/items/new', Livewire\Items\Edit::class)->middleware('can:edit-items')->name('items.create');
    Route::livewire('/items/{item}', Livewire\Items\Show::class)->name('items.show');
    Route::livewire('/items/{item}/edit', Livewire\Items\Edit::class)->middleware('can:edit-items')->name('items.edit');

    Route::middleware('can:move-stock')->group(function () {
        Route::livewire('/check-in', Livewire\Stock\CheckIn::class)->name('stock.in');
        Route::livewire('/check-out', Livewire\Stock\CheckOut::class)->name('stock.out');
    });

    Route::livewire('/cables', Livewire\Network\Cables::class)->name('network.cables');
    Route::livewire('/cables/check', Livewire\Network\CableCheck::class)->middleware('can:count-stock')->name('network.cables.check');
    Route::livewire('/cables/{kind}', Livewire\Network\CableKind::class)->name('network.cables.kind');
    Route::livewire('/optics', Livewire\Network\Optics::class)->name('network.optics');
    Route::livewire('/optics/check', Livewire\Network\OpticCheck::class)->middleware('can:count-stock')->name('network.optics.check');
    Route::livewire('/optics/{part}', Livewire\Network\OpticType::class)->name('network.optics.type');

    Route::livewire('/stock-check', Livewire\StockCheck::class)->middleware('can:count-stock')->name('stock.check');
    Route::livewire('/movements', Livewire\Movements::class)->name('movements.index');
    Route::livewire('/low-stock', Livewire\LowStock::class)->name('low-stock');

    Route::middleware('can:configure')->prefix('setup')->name('setup.')->group(function () {
        Route::livewire('/types', Livewire\Setup\ItemTypes::class)->name('types');
        Route::livewire('/fields', Livewire\Setup\CustomFields::class)->name('fields');
        Route::livewire('/groups', Livewire\Setup\FieldGroups::class)->name('groups');
        Route::livewire('/manufacturers', Livewire\Setup\Manufacturers::class)->name('manufacturers');
        Route::livewire('/tags', Livewire\Setup\Tags::class)->name('tags');
        Route::livewire('/network', Livewire\Setup\NetworkLists::class)->name('network');
    });

    Route::middleware('can:manage')->group(function () {
        Route::livewire('/locations', Livewire\Locations::class)->name('locations');
        Route::livewire('/users', Livewire\Users::class)->name('users');
        Route::livewire('/users/{user}', Livewire\UserProfile::class)->name('users.show');
        Route::livewire('/settings', Livewire\Settings::class)->name('settings');
        Route::livewire('/api-keys', Livewire\ApiKeys::class)->name('api-keys');
    });

    Route::livewire('/account', Livewire\Account::class)->name('account');

    Route::get('/labels', LabelController::class)->name('labels');

    Route::middleware('can:export')->group(function () {
        Route::get('/exports/items.csv', [ExportController::class, 'items'])->name('exports.items');
        Route::get('/exports/movements.csv', [ExportController::class, 'movements'])->name('exports.movements');
    });

    // The phone pages are gone; old links and home-screen shortcuts land somewhere useful.
    Route::get('/m/items/{item}/{rest?}', fn (Item $item) => redirect()->route('items.show', $item))->where('rest', '.*');
    Route::get('/m/{rest?}', fn () => redirect()->route('dashboard'))->where('rest', '.*');
});

if (app()->environment('local')) {
    Route::get('/dev/mail/{mail}', MailPreviewController::class)->middleware('auth')->name('dev.mail');
}
