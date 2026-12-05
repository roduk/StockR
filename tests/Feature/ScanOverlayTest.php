<?php

namespace Tests\Feature;

use App\Livewire\ScanOverlay;
use Livewire\Livewire;

class ScanOverlayTest extends StockTestCase
{
    public function test_every_page_has_the_scanner_when_barcodes_are_on(): void
    {
        $this->actingAs($this->staff());

        $this->get(route('dashboard'))->assertOk()->assertSee('open-scan')->assertSee('scan-overlay');
        $this->get(route('stock.in'))->assertOk()->assertSee('data-scan-target', false)->assertSee('Scan with the camera');
    }

    public function test_a_scanned_barcode_finds_the_item_with_its_actions(): void
    {
        $this->actingAs($this->staff());
        $fan = $this->item('CLG-F60-HS');

        Livewire::test(ScanOverlay::class)
            ->call('lookup', '5 012345 990011')
            ->assertSet('kind', 'item')
            ->assertSet('foundId', $fan->id)
            ->assertSee($fan->name)
            ->assertSee(route('stock.out', ['add' => $fan->id]), false)
            ->assertSee(route('items.show', $fan), false);
    }

    public function test_a_typed_shelf_code_finds_the_shelf_in_any_case(): void
    {
        $this->actingAs($this->staff());

        Livewire::test(ScanOverlay::class)
            ->set('code', 'b-03')
            ->call('submitCode')
            ->assertSet('kind', 'shelf')
            ->assertSee('Stock check')
            ->assertSet('code', '');
    }

    public function test_an_unknown_code_says_so_and_clear_resets(): void
    {
        $this->actingAs($this->staff());

        Livewire::test(ScanOverlay::class)
            ->call('lookup', 'NOPE-123')
            ->assertSee('has the code NOPE-123')
            ->call('clear')
            ->assertSet('message', null)
            ->assertSee('Nothing scanned yet');
    }

    public function test_old_phone_links_redirect(): void
    {
        $this->actingAs($this->staff());
        $fan = $this->item('CLG-F60-HS');

        $this->get('/m/scan')->assertRedirect(route('dashboard'));
        $this->get("/m/items/{$fan->id}/out")->assertRedirect(route('items.show', $fan));
    }
}
