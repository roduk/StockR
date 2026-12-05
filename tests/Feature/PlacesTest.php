<?php

namespace Tests\Feature;

use App\Livewire\Locations;
use App\Models\Container;
use App\Models\NetworkStock;
use App\Models\Room;
use App\Models\Shelf;
use App\Models\StockLevel;
use Livewire\Livewire;

/** Locations only manages places: add, rename, delete. */
class PlacesTest extends StockTestCase
{
    private function shelf(string $code): Shelf
    {
        return Shelf::where('code', $code)->firstOrFail();
    }

    public function test_locations_offers_no_stock_tools(): void
    {
        $this->actingAs($this->admin())
            ->get('/locations')
            ->assertDontSee('Stock check this shelf')
            ->assertDontSee('Move stock')
            ->assertDontSee('Check due');
    }

    public function test_a_shelf_code_is_renamed_and_kept_unique_in_its_room(): void
    {
        $this->actingAs($this->admin());
        $shelf = $this->shelf('C-03');

        Livewire::test(Locations::class)
            ->call('openPlace', 'shelf', $shelf->id)
            ->set('placeForm.name', 'c-02')
            ->call('savePlace')
            ->assertHasErrors('placeForm.name')
            ->set('placeForm.name', 'c-09')
            ->set('placeForm.detail', 'Fans')
            ->call('savePlace')
            ->assertHasNoErrors();

        $this->assertSame('c-09', $shelf->fresh()->code, 'Codes are kept as typed.');
        $this->assertSame('Fans', $shelf->fresh()->holds);
    }

    public function test_deleting_a_container_leaves_its_parts_on_the_shelf(): void
    {
        $this->actingAs($this->admin());
        $container = Container::where('code', 'C-02-2')->first();
        $level = StockLevel::where('container_id', $container->id)->first();

        Livewire::test(Locations::class)->call('openPlace', 'container', $container->id)->call('deletePlace')->assertHasNoErrors();

        $this->assertNull(Container::find($container->id));
        $this->assertNull($level->fresh()->container_id);
        $this->assertSame($this->shelf('C-02')->id, $level->fresh()->shelf_id);
    }

    public function test_a_shelf_or_room_holding_parts_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(Locations::class)
            ->call('openPlace', 'shelf', $this->shelf('C-02')->id)
            ->assertSee('Move them somewhere else from Items first')
            ->call('deletePlace')
            ->assertHasErrors('placeForm.delete');

        Livewire::test(Locations::class)
            ->call('openPlace', 'room', Room::where('name', 'Hall A')->value('id'))
            ->assertSee('Count them down to 0 on Cables or Optics first')
            ->call('deletePlace')
            ->assertHasErrors('placeForm.delete');

        $this->assertNotNull(Room::where('name', 'Hall A')->first());
    }

    public function test_an_empty_shelf_is_deleted_with_its_zero_counts(): void
    {
        $this->actingAs($this->admin());
        $shelf = $this->shelf('A-03');
        NetworkStock::where('shelf_id', $shelf->id)->update(['on_hand' => 0]);

        Livewire::test(Locations::class)->call('openPlace', 'shelf', $shelf->id)->call('deletePlace')->assertHasNoErrors();

        $this->assertNull(Shelf::find($shelf->id));
        $this->assertSame(0, NetworkStock::where('shelf_id', $shelf->id)->count());
    }

    public function test_places_at_other_sites_are_out_of_reach(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(Locations::class)->call('openPlace', 'shelf', $this->shelf('D-01')->id)->assertNotFound();
    }
}
