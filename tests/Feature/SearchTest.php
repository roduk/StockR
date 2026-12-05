<?php

namespace Tests\Feature;

use App\Livewire\Items\Edit;
use App\Livewire\QuickSearch;
use App\Models\Item;
use App\Models\Shelf;
use Livewire\Livewire;

class SearchTest extends StockTestCase
{
    public function test_custom_field_values_are_searchable(): void
    {
        $this->assertContains($this->item('STO-N38-U2')->id, Item::searchIds('MZQL23T8'));
    }

    public function test_quick_search_shows_stock_here_and_links_to_the_full_list(): void
    {
        $this->actingAs($this->staff());

        Livewire::test(QuickSearch::class)
            ->set('term', 'SATA SSD')
            ->assertSee('SATA SSD 960GB 2.5in')
            ->assertSee('164')
            ->assertSee('See every item matching')
            ->set('term', 'zzzz')
            ->assertSee('No items match');
    }

    public function test_the_top_bar_uses_quick_search_except_on_items(): void
    {
        $this->actingAs($this->staff());

        $this->get('/movements')->assertSee('quick-results', false);
        $this->get('/items')->assertDontSee('quick-results', false);
    }

    public function test_an_unreachable_search_server_falls_back_to_the_database(): void
    {
        config(['scout.driver' => 'meilisearch', 'scout.meilisearch.host' => 'http://127.0.0.1:9']);
        $this->actingAs($this->staff());

        $this->assertContains($this->item('PWR-16-PL')->id, Item::searchIds('PSU 1600W'));

        // Saving still works; the index catches up with scout:import later.
        $shelf = Shelf::where('code', 'C-02')->first();
        Livewire::test(Edit::class)
            ->set('form.name', 'Rack screws M6')
            ->set('form.room_id', (string) $shelf->room_id)
            ->set('form.shelf_id', (string) $shelf->id)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue(Item::where('name', 'Rack screws M6')->exists());
    }
}
