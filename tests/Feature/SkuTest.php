<?php

namespace Tests\Feature;

use App\Livewire\Items\Edit;
use App\Livewire\Items\Index;
use App\Models\Item;
use App\Models\Shelf;
use App\Support\Sku;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

class SkuTest extends StockTestCase
{
    private function newItem(string $name, string $sku = '')
    {
        $shelf = Shelf::where('code', 'C-02')->first();

        return Livewire::test(Edit::class)
            ->set('form.name', $name)
            ->set('form.sku', $sku)
            ->set('form.room_id', (string) $shelf->room_id)
            ->set('form.shelf_id', (string) $shelf->id);
    }

    public function test_a_blank_sku_gets_the_next_number_after_the_prefix(): void
    {
        $this->actingAs($this->staff());

        $this->newItem('Rack screws M6')->assertSee('Leave blank to use STKR-00001')->call('save')->assertHasNoErrors();
        $this->newItem('Cage nuts M6')->call('save')->assertHasNoErrors();

        $this->assertSame('STKR-00001', Item::where('name', 'Rack screws M6')->value('sku'));
        $this->assertSame('STKR-00002', Item::where('name', 'Cage nuts M6')->value('sku'));
        $this->assertSame(['Rack'], Item::where('name', 'Rack screws M6')->first()->thumbLines());
    }

    public function test_numbering_continues_after_codes_people_typed(): void
    {
        $this->actingAs($this->staff());

        $this->newItem('Blanking panel 1U', 'stkr-00041')->call('save')->assertHasNoErrors();
        $this->newItem('Blanking panel 2U', 'STKR-SPARE')->call('save')->assertHasNoErrors();

        $this->assertSame('STKR-00042', Sku::next());
    }

    public function test_the_prefix_comes_from_the_environment(): void
    {
        config(['stockr.sku_prefix' => 'ldn-']);
        $this->actingAs($this->staff());

        $this->newItem('Velcro ties')->call('save')->assertHasNoErrors();

        $this->assertSame('ldn-00001', Item::where('name', 'Velcro ties')->value('sku'));
    }

    public function test_import_rows_without_a_sku_are_created_with_one(): void
    {
        $this->actingAs($this->staff());
        $csv = UploadedFile::fake()->createWithContent('items.csv', "name,sku\nPatch lead 1m,\nPatch lead 2m,\nSFP28 10km,OPT-S28-LR\n");

        Livewire::test(Index::class)->set('csv', $csv)->call('import')->assertSet('importResult.created', 3);

        $this->assertSame(['STKR-00001', 'STKR-00002'], Item::where('name', 'like', 'Patch lead%')->orderBy('sku')->pluck('sku')->all());
    }
}
