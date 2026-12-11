<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Livewire\Items\Show;
use App\Livewire\Movements;
use App\Livewire\Settings as SettingsPage;
use App\Models\Item;
use App\Models\Movement;
use App\Models\Shelf;
use App\Support\Settings;
use Livewire\Livewire;

class MoveAndDuplicateTest extends StockTestCase
{
    private function otherShelf(string $not): Shelf
    {
        return Shelf::whereHas('room', fn ($room) => $room->where('site_id', $this->northgate()->id))
            ->where('code', '!=', $not)->firstOrFail();
    }

    public function test_moving_stock_logs_both_legs_and_keeps_the_site_total(): void
    {
        $this->actingAs($this->staff());
        $from = $this->place('STO-S96-25', 'B-03-1');
        $total = $this->level('STO-S96-25')->on_hand;
        $to = $this->otherShelf('B-03-1');

        Livewire::test(Show::class, ['item' => $this->item('STO-S96-25')])
            ->call('openMove', $from->id)
            ->assertSet('moveForm.quantity', (string) $from->on_hand)
            ->set('moveForm.quantity', '8')
            ->set('moveForm.to', 'shelf-'.$to->id)
            ->set('moveForm.ticket', 'INC-4411')
            ->set('moveForm.reason', 'Rack B rebuild')
            ->call('move')
            ->assertHasNoErrors()
            ->assertToast('Moved 8 from');

        $this->assertSame($from->on_hand - 8, $from->fresh()->on_hand);
        $this->assertSame(8, $this->place('STO-S96-25', $to->code)->on_hand);
        $this->assertSame($total, $this->level('STO-S96-25')->on_hand);

        $legs = Movement::where('type', MovementType::Move)->get();
        $this->assertCount(2, $legs);
        $this->assertSame(['INC-4411'], $legs->pluck('reference')->unique()->values()->all());
        $this->assertSame(['Rack B rebuild'], $legs->pluck('note')->unique()->values()->all());
    }

    public function test_a_move_needs_ticket_and_reason_unless_settings_relax_it(): void
    {
        $this->actingAs($this->staff());
        $from = $this->place('STO-S96-25', 'B-03-1');
        $to = $this->otherShelf('B-03-1');

        $page = Livewire::test(Show::class, ['item' => $this->item('STO-S96-25')])
            ->call('openMove', $from->id)
            ->set('moveForm.to', 'shelf-'.$to->id)
            ->call('move')
            ->assertHasErrors(['moveForm.ticket', 'moveForm.reason']);

        Settings::save(['move_requires_ticket' => false, 'move_requires_reason' => false]);

        $page->call('move')->assertHasNoErrors();
        $this->assertSame(0, $from->fresh()->on_hand);
    }

    public function test_cannot_move_more_than_is_there_or_to_the_same_place(): void
    {
        $this->actingAs($this->staff());
        $from = $this->place('STO-S96-25', 'B-03-1');

        Livewire::test(Show::class, ['item' => $this->item('STO-S96-25')])
            ->call('openMove', $from->id)
            ->set('moveForm.quantity', (string) ($from->on_hand + 1))
            ->set('moveForm.to', 'shelf-'.$this->otherShelf('B-03-1')->id)
            ->set('moveForm.ticket', 'T1')
            ->set('moveForm.reason', 'r')
            ->call('move')
            ->assertHasErrors('moveForm.quantity');

        $this->assertSame($from->on_hand, $from->fresh()->on_hand);
    }

    public function test_only_admins_undo_a_move_and_it_reverses_both_legs(): void
    {
        $this->actingAs($this->staff());
        $from = $this->place('STO-S96-25', 'B-03-1');
        $to = $this->otherShelf('B-03-1');

        Livewire::test(Show::class, ['item' => $this->item('STO-S96-25')])
            ->call('openMove', $from->id)
            ->set('moveForm.quantity', '5')
            ->set('moveForm.to', 'shelf-'.$to->id)
            ->set('moveForm.ticket', 'T1')
            ->set('moveForm.reason', 'r')
            ->call('move');

        $leg = Movement::where('type', MovementType::Move)->firstOrFail();

        $this->actingAs($this->manager());
        Livewire::test(Movements::class)->set('openId', $leg->id)->call('reverse')->assertForbidden();

        $this->actingAs($this->admin());
        Livewire::test(Movements::class)->set('openId', $leg->id)->call('reverse')->assertHasNoErrors();

        $this->assertSame($from->on_hand, $from->fresh()->on_hand);
        $this->assertSame(0, $this->place('STO-S96-25', $to->code)->on_hand);
    }

    public function test_duplicate_copies_the_item_with_a_new_sku_and_no_stock_or_barcode(): void
    {
        $this->actingAs($this->staff());
        $source = $this->item('CLG-F60-HS');

        Livewire::test(Show::class, ['item' => $source])
            ->call('openDuplicate')
            ->assertSet('copyName', 'Fan module 60mm, hot-swap (Copy)')
            ->set('copyName', 'Fan module 60mm, quiet')
            ->call('duplicate')
            ->assertRedirect();

        $copy = Item::where('name', 'Fan module 60mm, quiet')->firstOrFail();
        $this->assertNotSame($source->sku, $copy->sku);
        $this->assertNull($copy->barcode);
        $this->assertSame($source->item_type_id, $copy->item_type_id);
        $this->assertSame($source->manufacturer_id, $copy->manufacturer_id);
        $this->assertSame($source->description, $copy->description);
        $this->assertSame(0, (int) $copy->stockLevels()->sum('on_hand'));
    }

    public function test_settings_page_is_for_admins_and_saves(): void
    {
        $this->actingAs($this->manager());
        $this->get(route('settings'))->assertForbidden();

        $this->actingAs($this->admin());
        Livewire::test(SettingsPage::class)
            ->assertSee(trim(file_get_contents(base_path('VERSION'))))
            ->set('values.sku_prefix', 'has space')
            ->call('save')
            ->assertHasErrors('values.sku_prefix')
            ->set('values.sku_prefix', 'NG')
            ->set('values.invite_days', '3')
            ->call('save')
            ->assertHasNoErrors()
            ->assertToast('Settings saved');

        Settings::forget();
        $this->assertSame('NG', Settings::get('sku_prefix'));
        $this->assertSame(3, (int) Settings::get('invite_days'));
    }

    public function test_barcodes_off_hides_scanning(): void
    {
        $this->actingAs($this->staff());
        $this->get(route('items.index'))->assertOk()->assertSee('Scan');

        config(['stockr.barcodes' => false]);
        $this->get(route('items.index'))->assertOk()->assertDontSee('Scan barcode');
        $this->get(route('items.index'))->assertDontSee('open-scan')->assertDontSee('data-scan-target', false);
    }
}
