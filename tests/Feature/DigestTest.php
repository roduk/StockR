<?php

namespace Tests\Feature;

use App\Mail\DailyDigestMail;
use Illuminate\Support\Facades\Mail;

class DigestTest extends StockTestCase
{
    public function test_digest_goes_to_followers_and_lists_low_stock(): void
    {
        Mail::fake();

        $this->artisan('stockr:digest', ['--site' => $this->northgate()->id])->assertSuccessful();

        Mail::assertSent(DailyDigestMail::class, fn ($mail) => $mail->hasTo('admin@stockr.test'));
        $html = (new DailyDigestMail($this->northgate()))->render();
        $this->assertStringContainsString('DDR5 64GB RDIMM 4800', $html);
        $this->assertStringContainsString('Out of stock', $html);
        $this->assertStringContainsString('Store room C', $html);
    }
}
