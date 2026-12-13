<?php

namespace Tests\Feature;

use App\Livewire\Items\Show;
use App\Livewire\Stock\CheckOut;
use App\Models\ApiKey;
use App\Models\Reservation;
use App\Models\Shelf;
use App\Models\Site;
use App\Services\Reservations;
use App\Services\StockLedger;
use App\Support\Place;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Reserved stock stays in stock but cannot be checked out or moved to another site. */
class ReservationsTest extends StockTestCase
{
    private function hold(int $quantity, ?string $note = 'Rack C build'): Reservation
    {
        return app(Reservations::class)->reserve($this->item('STO-S96-25'), $this->northgate(), $this->admin(), $quantity, $note);
    }

    public function test_stock_is_reserved_and_removed_from_the_item_page(): void
    {
        $this->actingAs($this->staff());
        $item = $this->item('STO-S96-25');

        $page = Livewire::test(Show::class, ['item' => $item])
            ->call('openReserve')
            ->assertSet('reserveForm.site', (string) $this->northgate()->id)
            ->set('reserveForm.quantity', '10')
            ->set('reserveForm.note', 'Rack C build, INC-4411')
            ->call('reserve')
            ->assertHasNoErrors()
            ->assertSee('Rack C build, INC-4411')
            ->assertSee('10 reserved, 154 free');

        $reservation = Reservation::firstOrFail();
        $this->assertSame(164, $this->level('STO-S96-25')->on_hand);

        $page->call('releaseReservation', $reservation->id)->assertDontSee('Rack C build, INC-4411');
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_cannot_reserve_more_than_is_free(): void
    {
        $this->hold(160);
        $this->actingAs($this->staff());

        Livewire::test(Show::class, ['item' => $this->item('STO-S96-25')])
            ->call('openReserve')
            ->set('reserveForm.quantity', '5')
            ->call('reserve')
            ->assertHasErrors('reserveForm.quantity');

        $this->assertSame(160, (int) Reservation::sum('quantity'));
    }

    public function test_check_out_cannot_take_reserved_stock(): void
    {
        $this->hold(160);
        $item = $this->item('STO-S96-25');
        $ledger = app(StockLedger::class);

        try {
            $ledger->checkOut($this->northgate(), $this->admin(), [$item->id => 10], null, null);
            $this->fail('Reserved stock was checked out.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('160 ', $e->getMessage());
        }

        $ledger->checkOut($this->northgate(), $this->admin(), [$item->id => 4], null, null);
        $this->assertSame(160, $this->level('STO-S96-25')->on_hand);
    }

    public function test_check_out_page_offers_only_the_free_stock(): void
    {
        $this->hold(160);
        $item = $this->item('STO-S96-25');
        $this->actingAs($this->staff());

        Livewire::test(CheckOut::class)
            ->call('addItem', $item->id)
            ->call('setQuantity', $item->id, 10)
            ->assertSee('160')
            ->assertSee('Take 4')
            ->call('reduce', $item->id)
            ->assertSet('lines.'.$item->id, 4);
    }

    public function test_reserved_stock_moves_within_its_site_but_not_away(): void
    {
        $this->hold(164);
        $ledger = app(StockLedger::class);
        $from = $this->place('STO-S96-25', 'B-03-1');
        $shelf = Shelf::whereHas('room', fn ($room) => $room->where('site_id', $this->northgate()->id))->where('code', '!=', 'B-03-1')->firstOrFail();
        $southbank = Site::where('name', 'Southbank DC')->firstOrFail();

        $ledger->transfer($from, $this->northgate(), Place::fromToken('shelf-'.$shelf->id, $this->northgate()), 2, $this->admin(), null, null);
        $this->assertSame(164, $this->level('STO-S96-25')->on_hand);

        $this->expectException(ValidationException::class);
        $ledger->transfer($from->fresh(), $southbank, Place::fromToken('room-'.$southbank->rooms()->firstOrFail()->id, $southbank), 2, $this->admin(), null, null);
    }

    public function test_the_api_reserves_lists_and_removes(): void
    {
        [, $secret] = ApiKey::issue('Parts sync', ['reservations:read', 'reservations:write', 'items:read', 'movements:write'], $this->admin());
        $api = $this->withToken($secret)->withHeader('Accept', 'application/json');
        $item = $this->item('STO-S96-25');

        $created = $api->postJson('/api/v1/reservations', [
            'itemId' => $item->id, 'siteId' => $this->northgate()->id, 'quantity' => 160, 'note' => 'WO-1042',
        ])->assertCreated()->assertJsonPath('data.userName', 'Parts sync (API)');

        $api->postJson('/api/v1/reservations', ['itemId' => $item->id, 'siteId' => $this->northgate()->id, 'quantity' => 5])->assertUnprocessable();

        $stock = collect($api->getJson("/api/v1/items/{$item->id}")->json('data.stock'))->firstWhere('siteId', $this->northgate()->id);
        $this->assertSame([164, 160, 4], [$stock['onHand'], $stock['reserved'], $stock['free']]);

        $api->postJson('/api/v1/movements', [
            'externalKey' => 'reserved-1', 'itemId' => $item->id, 'siteId' => $this->northgate()->id, 'quantity' => -10,
        ])->assertUnprocessable();

        $api->getJson("/api/v1/reservations?itemId={$item->id}")->assertOk()->assertJsonPath('data.0.note', 'WO-1042');
        $api->deleteJson('/api/v1/reservations/'.$created->json('data.id'))->assertNoContent();
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_the_api_needs_the_reservation_permissions(): void
    {
        [, $secret] = ApiKey::issue('Parts sync', ['items:read'], $this->admin());
        $api = $this->withToken($secret)->withHeader('Accept', 'application/json');

        $api->getJson('/api/v1/reservations')->assertForbidden();
        $api->postJson('/api/v1/reservations', [])->assertForbidden();
        $api->deleteJson('/api/v1/reservations/'.$this->hold(1)->id)->assertForbidden();
    }
}
