<?php

namespace Tests\Feature;

use App\Livewire\Account;
use App\Models\Item;
use App\Services\ItemImporter;
use App\Support\Csv;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

class SecurityTest extends StockTestCase
{
    public function test_exported_text_cannot_run_as_a_spreadsheet_formula(): void
    {
        Item::orderBy('name')->firstOrFail()->update(['name' => '=HYPERLINK("http://example.com")']);

        $csv = $this->actingAs($this->admin())->get(route('exports.items'))->assertOk()->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertSame(['-4', '+2', -4, 'Plain'], array_map(Csv::escape(...), ['-4', '+2', -4, 'Plain']));
    }

    public function test_an_exported_file_imports_the_original_text_back(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "name,sku,description\n\"'@home kit\",SEC-1,\"'quoted'\"\n");

        app(ItemImporter::class)->import($path, $this->admin());
        unlink($path);

        $item = Item::where('sku', 'SEC-1')->firstOrFail();
        $this->assertSame('@home kit', $item->name);
        $this->assertSame("'quoted'", $item->description);
    }

    public function test_recovery_codes_cannot_be_switched_on_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs($this->admin())->test(Account::class)->set('showRecovery', true);
    }

    public function test_a_changed_password_signs_out_other_sessions(): void
    {
        $user = $this->staff();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->get('/account')->assertOk();

        $user->forceFill(['password' => Hash::make('a different password')])->save();
        $this->app['auth']->forgetGuards();

        $this->get('/account')->assertRedirect(route('login'));
    }

    public function test_forged_addresses_do_not_get_round_the_sign_in_limit(): void
    {
        $email = $this->staff()->email;
        $attempt = fn (int $n) => $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$n}"])
            ->post('/login', ['email' => $email, 'password' => 'wrong']);

        foreach (range(1, 20) as $n) {
            $this->assertNotSame(429, $attempt($n)->status());
        }

        $attempt(21)->assertStatus(429);
    }
}
