<?php

namespace Tests\Feature;

use App\Livewire\Setup\FieldEditor;
use App\Livewire\Setup\ItemTypes;
use App\Livewire\Stock\CheckIn;
use App\Livewire\Stock\CheckOut;
use App\Models\Container;
use App\Models\CustomField;
use App\Models\Movement;
use App\Models\Shelf;
use App\Services\StockLedger;
use App\Support\Place;
use Livewire\Livewire;

class StockPlacesTest extends StockTestCase
{
    public function test_check_in_starts_where_most_of_a_part_already_is(): void
    {
        $this->actingAs($this->staff());
        $ssd = $this->item('STO-S96-25');

        Livewire::test(CheckIn::class)
            ->call('addItem', $ssd->id, 4)
            ->assertSet("places.{$ssd->id}", $this->place('STO-S96-25', 'B-03-1')->token())
            ->call('commitRun')
            ->assertHasNoErrors();

        $this->assertSame(148, $this->place('STO-S96-25', 'B-03-1')->on_hand);
        $this->assertSame(168, $this->level('STO-S96-25')->on_hand);
    }

    public function test_a_part_new_to_the_site_needs_a_place_before_check_in(): void
    {
        $this->actingAs($this->staff());
        $psu = $this->item('PWR-20-TI');

        $run = Livewire::test(CheckIn::class)
            ->call('addItem', $psu->id, 3)
            ->assertSet("places.{$psu->id}", null)
            ->call('commitRun')
            ->assertHasErrors(["places.{$psu->id}", 'lines']);

        $run->call('placeByCode', $psu->id, 'zz-99')->assertHasErrors("places.{$psu->id}")
            ->call('placeByCode', $psu->id, 'c-01-5')
            ->assertSet("places.{$psu->id}", 'container-'.Container::where('code', 'C-01-5')->value('id'))
            ->call('commitRun')
            ->assertHasNoErrors();

        $this->assertSame(3, $this->place('PWR-20-TI', 'C-01-5')->on_hand);
    }

    public function test_every_line_can_go_to_one_shelf_and_a_scanned_label_places_the_last_part(): void
    {
        $this->actingAs($this->staff());
        $ssd = $this->item('STO-S96-25');
        $fan = $this->item('CLG-F60-HS');
        $shelf = Shelf::where('code', 'C-03')->first();

        Livewire::test(CheckIn::class)
            ->call('addItem', $ssd->id)
            ->call('addItem', $fan->id)
            ->call('setAllPlaces', 'shelf-'.$shelf->id)
            ->assertSet("places.{$ssd->id}", 'shelf-'.$shelf->id)
            ->assertSet("places.{$fan->id}", 'shelf-'.$shelf->id)
            ->set('scan', 'B-03-3')
            ->call('scanned')
            ->assertSet("places.{$fan->id}", 'container-'.Container::where('code', 'B-03-3')->value('id'));
    }

    public function test_a_place_at_another_site_is_refused(): void
    {
        $this->actingAs($this->staff());
        $ssd = $this->item('STO-S96-25');
        $southbank = Shelf::where('code', 'E-03')->first();

        Livewire::test(CheckIn::class)
            ->call('addItem', $ssd->id)
            ->call('setPlace', $ssd->id, 'shelf-'.$southbank->id)
            ->assertHasErrors('place');
    }

    public function test_check_out_takes_from_the_chosen_place(): void
    {
        $this->actingAs($this->staff());
        $ssd = $this->item('STO-S96-25');
        $second = $this->place('STO-S96-25', 'C-03');

        Livewire::test(CheckOut::class)
            ->call('addItem', $ssd->id, 25)
            ->call('setSource', $ssd->id, $second->id)
            ->call('commitRun')
            ->assertHasErrors('lines')
            ->call('reduce', $ssd->id)
            ->assertSet("lines.{$ssd->id}", 20)
            ->call('commitRun')
            ->assertHasNoErrors();

        $this->assertSame(0, $second->fresh()->on_hand);
        $this->assertSame(144, $this->place('STO-S96-25', 'B-03-1')->on_hand);
        $this->assertSame('C-03', Movement::latest('id')->value('from_label'));
    }

    public function test_fields_asked_on_a_run_are_saved_on_each_movement(): void
    {
        $this->actingAs($this->staff());
        $ticket = CustomField::where('name', 'ticket')->first();
        $ticket->update(['required' => true]);
        $ssd = $this->item('STO-S96-25');
        $fan = $this->item('CLG-F60-HS');

        Livewire::test(CheckOut::class)
            ->assertSee('Ticket')
            ->call('addItem', $ssd->id)
            ->call('addItem', $fan->id)
            ->call('commitRun')
            ->assertHasErrors("asked.{$ticket->id}")
            ->set("asked.{$ticket->id}", 'INC-48211')
            ->call('commitRun')
            ->assertHasNoErrors();

        $movements = Movement::with('fieldEntries')->latest('id')->take(2)->get();
        $this->assertSame(['INC-48211', 'INC-48211'], $movements->map(fn ($movement) => $movement->fieldEntries->first()->value)->all());
        $this->get('/items/'.$ssd->id)->assertSee('INC-48211');
    }

    public function test_moving_a_part_gathers_every_place_into_one(): void
    {
        $ledger = app(StockLedger::class);
        $level = $this->level('STO-S96-25');
        $shelf = Shelf::with('room')->where('code', 'B-03')->first();

        $ledger->relocate($level, new Place($shelf, null));

        $level->refresh();
        $this->assertSame(164, $level->on_hand);
        $this->assertSame(1, $level->places()->count());
        $this->assertSame($shelf->id, $level->shelf_id);
        $this->assertNull($level->container_id);
    }

    public function test_movement_fields_are_set_up_with_where_they_are_asked(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(FieldEditor::class)
            ->call('open')
            ->set('form.label', 'Rack')
            ->set('form.describes', 'movement')
            ->set('form.asked_on', ['optics.out', 'items.out', 'nowhere.in'])
            ->call('save')
            ->assertHasErrors('form.asked_on.2')
            ->set('form.asked_on', ['optics.out', 'items.out'])
            ->set('form.required', true)
            ->call('save')
            ->assertHasNoErrors();

        $rack = CustomField::where('name', 'rack')->firstOrFail();
        $this->assertSame('movement', $rack->describes);
        $this->assertSame(['items.out', 'optics.out'], $rack->asked_on);
        $this->assertTrue($rack->required);
        $this->assertSame('Asked on check out and removing optics · required', $rack->askedSummary());
        $this->assertTrue(CustomField::askedOn('optics.out')->contains('id', $rack->id));

        // Only part fields can go on an item type.
        Livewire::test(ItemTypes::class)->call('addField', $rack->id)->assertNotFound();
    }
}
