<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Mail\OutOfStockMail;
use App\Models\Movement;
use App\Models\StockLevel;
use App\Services\StockLedger;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class LedgerTest extends StockTestCase
{
    public function test_demo_ledger_ends_on_every_count(): void
    {
        foreach (StockLevel::all() as $level) {
            $last = Movement::where('stock_level_id', $level->id)->orderByDesc('created_at')->orderByDesc('id')->first();
            $this->assertSame($level->on_hand, $last->on_hand_after, "Ledger for level {$level->id} does not end on its count.");
        }
    }

    public function test_check_in_adds_stock(): void
    {
        $item = $this->item('PWR-20-TI');
        app(StockLedger::class)->checkIn($this->northgate(), $this->staff(), [$item->id => 16], 'Delta delivery', null);

        $this->assertSame(16, $this->level('PWR-20-TI')->on_hand);
    }

    public function test_check_out_refuses_to_go_negative(): void
    {
        $this->expectException(ValidationException::class);
        app(StockLedger::class)->checkOut($this->northgate(), $this->staff(), [$this->item('CLG-F60-HS')->id => 4], null, null);
    }

    public function test_running_out_mails_alert_followers(): void
    {
        Mail::fake();
        app(StockLedger::class)->checkOut($this->northgate(), $this->staff(), [$this->item('CLG-F60-HS')->id => 3], 'Rack build', null);

        $this->assertSame(0, $this->level('CLG-F60-HS')->on_hand);
        Mail::assertSent(OutOfStockMail::class, fn ($mail) => $mail->hasTo('admin@stockr.test'));
    }

    public function test_undo_restores_count_once(): void
    {
        $ledger = app(StockLedger::class);
        $out = $ledger->checkOut($this->northgate(), $this->staff(), [$this->item('STO-S96-25')->id => 5], null, null)->first();

        $ledger->reverse($out, $this->admin());
        $this->assertSame(144, $this->place('STO-S96-25', 'B-03-1')->on_hand);
        $this->assertSame(164, $this->level('STO-S96-25')->on_hand);

        $this->expectException(ValidationException::class);
        $ledger->reverse($out->fresh(), $this->admin());
    }

    public function test_stock_check_logs_only_differences(): void
    {
        $blank = $this->place('MNT-B1U-TL', 'C-02-2');
        $ssd = $this->place('STO-S96-25', 'B-03-1');

        $movements = app(StockLedger::class)->stockCheck($this->staff(), [$blank->id => 176, $ssd->id => 140], 'two damaged');

        $this->assertCount(1, $movements);
        $this->assertSame(-4, $movements->first()->quantity);
        $this->assertSame(MovementType::Adjust, $movements->first()->type);
        $this->assertSame($ssd->id, $movements->first()->stock_place_id);
        $this->assertSame(160, $this->level('STO-S96-25')->on_hand);
        $this->assertTrue($blank->fresh()->last_counted_at->isToday());
    }
}
