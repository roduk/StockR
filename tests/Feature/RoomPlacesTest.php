<?php

namespace Tests\Feature;

use App\Livewire\Items\Edit;
use App\Livewire\Items\Index;
use App\Livewire\Locations;
use App\Livewire\Movements;
use App\Livewire\Stock\CheckIn;
use App\Livewire\StockCheck;
use App\Models\CustomField;
use App\Models\FieldEntry;
use App\Models\Item;
use App\Models\Movement;
use App\Models\Room;
use App\Models\StockLevel;
use App\Models\StockPlace;
use App\Services\StockLedger;
use App\Support\Place;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Stock kept straight in a room, deleting items, and the movements item link. */
class RoomPlacesTest extends StockTestCase
{
    private function room(string $name = 'Store room C'): Room
    {
        return Room::where('site_id', $this->northgate()->id)->where('name', $name)->firstOrFail();
    }

    public function test_stock_can_be_checked_in_straight_to_a_room(): void
    {
        $this->actingAs($this->staff());
        $psu = $this->item('PWR-20-TI');
        $room = $this->room();

        Livewire::test(CheckIn::class)
            ->call('addItem', $psu->id, 3)
            ->call('setPlace', $psu->id, 'room-'.$room->id)
            ->assertSet("places.{$psu->id}", 'room-'.$room->id)
            ->call('commitRun')
            ->assertHasNoErrors();

        $place = $this->place('PWR-20-TI', 'Store room C');
        $this->assertSame($room->id, $place->room_id);
        $this->assertNull($place->shelf_id);
        $this->assertSame(3, $place->on_hand);
        $this->assertSame('Store room C', $place->path());

        $level = $this->level('PWR-20-TI');
        $this->assertSame($room->id, $level->room_id);
        $this->assertSame('Store room C', $level->code());
        $this->assertSame('Store room C', Movement::latest('id')->first()->to_label);
    }

    public function test_a_room_at_another_site_is_refused(): void
    {
        $this->actingAs($this->staff());
        $psu = $this->item('PWR-20-TI');
        $elsewhere = Room::where('site_id', '!=', $this->northgate()->id)->firstOrFail();

        $this->expectException(ValidationException::class);
        Place::fromToken('room-'.$elsewhere->id, $this->northgate());
    }

    public function test_a_new_item_can_go_in_a_room_without_a_shelf(): void
    {
        $this->actingAs($this->staff());
        $room = $this->room();

        Livewire::test(Edit::class)
            ->set('form.name', 'Rack screws M6')
            ->set('form.opening', '200')
            ->call('save')
            ->assertHasErrors('form.room_id')
            ->set('form.room_id', (string) $room->id)
            ->call('save')
            ->assertHasNoErrors();

        $item = Item::where('name', 'Rack screws M6')->firstOrFail();
        $place = StockPlace::whereHas('level', fn ($level) => $level->where('item_id', $item->id))->sole();
        $this->assertSame($room->id, $place->room_id);
        $this->assertNull($place->shelf_id);
        $this->assertSame(200, $place->on_hand);
    }

    public function test_room_stock_is_counted_on_stock_check(): void
    {
        $this->actingAs($this->staff());
        $room = $this->room();
        $psu = $this->item('PWR-20-TI');
        $ledger = app(StockLedger::class);
        $ledger->checkIn($this->northgate(), $this->staff(), [$psu->id => ['quantity' => 5, 'place' => 'room-'.$room->id]], null, null);
        $place = $this->place('PWR-20-TI', 'Store room C');

        $check = Livewire::test(StockCheck::class)
            ->assertSee('No shelf')
            ->call('chooseRoom', $room->id)
            ->assertSet("counts.{$place->id}", '5')
            ->assertSee('Store room C, no shelf')
            ->set("counts.{$place->id}", '4')
            ->call('addFound', $this->item('STO-S96-25')->id)
            ->set('found.'.$this->item('STO-S96-25')->id, '2')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(4, $place->fresh()->on_hand);
        $this->assertNotNull($place->fresh()->last_counted_at);
        $this->assertSame(2, $this->place('STO-S96-25', 'Store room C')->on_hand);
        $check->assertSet('room', null);
    }

    public function test_items_can_be_moved_into_a_room(): void
    {
        $this->actingAs($this->staff());
        $room = $this->room('Hall B');
        $ssd = $this->item('STO-S96-25');
        $total = $this->level('STO-S96-25')->on_hand;

        Livewire::test(Index::class)
            ->set('selected', [$ssd->id])
            ->call('openMove')
            ->set('moveTarget', 'room-'.$room->id)
            ->call('move')
            ->assertHasNoErrors();

        $places = $this->level('STO-S96-25')->places()->where('on_hand', '>', 0)->get();
        $this->assertCount(1, $places);
        $this->assertSame($room->id, $places->first()->room_id);
        $this->assertSame($total, $places->first()->on_hand);
    }

    public function test_a_room_holding_stock_cannot_be_deleted(): void
    {
        $room = $this->room();
        $this->actingAs($this->admin());
        $psu = $this->item('PWR-20-TI');
        app(StockLedger::class)->checkIn($this->northgate(), $this->admin(), [$psu->id => ['quantity' => 1, 'place' => 'room-'.$room->id]], null, null);

        Livewire::test(Locations::class)
            ->call('openPlace', 'room', $room->id)
            ->call('deletePlace')
            ->assertHasErrors('placeForm.delete');

        $this->assertNotNull($room->fresh());
    }

    public function test_an_item_with_no_stock_can_be_deleted_with_its_history(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff);
        $ledger = app(StockLedger::class);
        $room = $this->room();
        $item = Item::create(['name' => 'Spare caddy', 'sku' => 'CAD-01']);
        $field = CustomField::create(['name' => 'caddyjob', 'label' => 'Caddy job', 'type' => 'text', 'describes' => 'movement', 'asked_on' => ['items.in']]);

        $in = $ledger->checkIn($this->northgate(), $staff, [$item->id => ['quantity' => 2, 'place' => 'room-'.$room->id]], null, null)->first();
        FieldEntry::create(['custom_field_id' => $field->id, 'subject_type' => $in->getMorphClass(), 'subject_id' => $in->id, 'value' => 'INC-1']);

        Livewire::test(Edit::class, ['item' => $item])
            ->assertSee('Some is still in stock')
            ->call('deleteItem')
            ->assertHasErrors('delete');
        $this->assertNotNull($item->fresh());

        // An undone movement points at the one it undid; both must go.
        $ledger->reverse($in, $staff);
        $this->assertTrue($item->isOutEverywhere());

        Livewire::test(Edit::class, ['item' => $item])
            ->call('deleteItem')
            ->assertHasNoErrors()
            ->assertRedirect(route('items.index'));

        $this->assertNull($item->fresh());
        $this->assertSame(0, Movement::where('item_id', $item->id)->count());
        $this->assertSame(0, StockLevel::where('item_id', $item->id)->count());
        $this->assertSame(0, FieldEntry::where('subject_type', $in->getMorphClass())->where('subject_id', $in->id)->count());
    }

    public function test_movements_link_to_their_item(): void
    {
        $this->actingAs($this->staff());
        $movement = Movement::where('site_id', $this->northgate()->id)->latest('created_at')->latest('id')->firstOrFail();

        Livewire::test(Movements::class)
            ->assertSeeHtml('href="'.route('items.show', $movement->item).'"');
    }
}
