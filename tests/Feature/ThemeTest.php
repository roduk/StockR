<?php

namespace Tests\Feature;

use App\Livewire\Account;
use Livewire\Livewire;

class ThemeTest extends StockTestCase
{
    public function test_pages_are_light_until_someone_picks_dark(): void
    {
        $this->get('/login')->assertSee('data-theme="light"', false);

        $staff = $this->staff();
        $this->actingAs($staff)->get('/')->assertSee('data-theme="light"', false);

        Livewire::test(Account::class)
            ->assertSet('theme', 'light')
            ->set('theme', 'dark')
            ->assertHasNoErrors();

        $this->assertSame('dark', $staff->fresh()->theme);
        $this->actingAs($staff->fresh())->get('/items')->assertSee('data-theme="dark"', false);
    }

    public function test_only_known_themes_are_saved(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff);

        Livewire::test(Account::class)->set('theme', 'neon')->assertHasErrors('theme');
        $this->assertSame('light', $staff->fresh()->theme);
    }
}
