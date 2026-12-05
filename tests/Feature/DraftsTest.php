<?php

namespace Tests\Feature;

use App\Livewire\Items\Edit;
use App\Livewire\Stock\CheckIn;
use App\Livewire\Stock\CheckOut;
use App\Livewire\StockCheck;
use App\Models\Shelf;
use App\Models\StockLevel;
use Livewire\Livewire;

/** Unsaved work is kept in the browser; these cover the server half of that. */
class DraftsTest extends StockTestCase
{
    public function test_pages_name_a_draft_per_person_and_task(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff);

        $this->get('/check-in')->assertSee($staff->id.':check-in:'.$this->northgate()->id, false);
        $this->get('/items/new')->assertSee($staff->id.':item:new', false);
        $this->get('/items/'.$this->item('PWR-16-PL')->id.'/edit')->assertSee($staff->id.':item:'.$this->item('PWR-16-PL')->id, false);
    }

    public function test_check_in_takes_back_its_list_and_drops_unknown_parts(): void
    {
        $this->actingAs($this->staff());
        $psu = $this->item('PWR-16-PL');

        Livewire::test(CheckIn::class)
            ->call('restoreDraft', ['lines' => [$psu->id => 6, 999999 => 2], 'reference' => 'Delta delivery', 'note' => 3])
            ->assertSet('lines', [$psu->id => 6])
            ->assertSet('reference', 'Delta delivery')
            ->assertSet('note', '')
            ->assertSee('Check in 6 units');
    }

    public function test_a_part_added_from_a_link_stays_on_the_restored_list(): void
    {
        $this->actingAs($this->staff());
        $psu = $this->item('PWR-16-PL');
        $fan = $this->item('CLG-F60-HS');

        Livewire::withQueryParams(['add' => (string) $fan->id])->test(CheckOut::class)
            ->call('restoreDraft', ['lines' => [$psu->id => 2]])
            ->assertSet('lines', [$psu->id => 2, $fan->id => 1]);
    }

    public function test_saving_or_clearing_a_run_clears_the_draft(): void
    {
        $this->actingAs($this->staff());

        Livewire::test(CheckIn::class)->call('addItem', $this->item('PWR-16-PL')->id, 2)->call('commitRun')->assertDispatched('draft-clear');
        Livewire::test(CheckIn::class)->call('addItem', $this->item('PWR-16-PL')->id, 2)->call('discard')->assertDispatched('draft-clear');
    }

    public function test_item_form_takes_back_known_fields_only(): void
    {
        $this->actingAs($this->staff());
        $shelf = Shelf::where('code', 'C-02')->first();

        $form = Livewire::test(Edit::class)
            ->call('restoreDraft', ['form' => ['name' => 'Rack screws M6', 'room_id' => (string) $shelf->room_id, 'shelf_id' => (string) $shelf->id, 'is_admin' => '1'], 'fields' => []])
            ->assertSet('form.name', 'Rack screws M6')
            ->assertSet('form.site_id', (string) $this->northgate()->id);

        $this->assertArrayNotHasKey('is_admin', $form->get('form'));
        $form->call('save')->assertHasNoErrors()->assertDispatched('draft-clear');
    }

    public function test_stock_check_takes_back_counts_for_a_shelf_at_this_site_only(): void
    {
        $this->actingAs($this->staff());
        $shelf = Shelf::where('code', 'C-02')->first();
        $blank = StockLevel::where('item_id', $this->item('MNT-B1U-TL')->id)->where('site_id', $this->northgate()->id)->first();

        Livewire::test(StockCheck::class)
            ->call('restoreDraft', ['shelf' => $shelf->id, 'counts' => [$blank->id => '170'], 'found' => [], 'note' => ''])
            ->assertSet('shelf', $shelf->id)
            ->assertSet("counts.{$blank->id}", '170')
            ->assertSee('Shelf C-02');

        Livewire::test(StockCheck::class)
            ->call('restoreDraft', ['shelf' => Shelf::where('code', 'D-01')->value('id'), 'counts' => ['1' => '5']])
            ->assertSet('shelf', null)
            ->assertSet('counts', []);
    }
}
