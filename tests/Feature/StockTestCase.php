<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Item;
use App\Models\Site;
use App\Models\StockLevel;
use App\Models\StockPlace;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Feature tests run on the initial admin plus the optional demo data. */
abstract class StockTestCase extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DemoSeeder::class;

    protected function admin(): User
    {
        return User::where('email', 'admin@stockr.test')->firstOrFail();
    }

    protected function user(Role $role): User
    {
        $user = User::factory()->create([
            'role' => $role,
            'all_sites' => false,
            'current_site_id' => $this->northgate()->id,
        ]);
        $user->sites()->sync([$this->northgate()->id]);

        return $user;
    }

    protected function manager(): User
    {
        return $this->user(Role::Manager);
    }

    protected function staff(): User
    {
        return $this->user(Role::Staff);
    }

    protected function northgate(): Site
    {
        return Site::where('name', 'Northgate DC')->firstOrFail();
    }

    protected function item(string $sku): Item
    {
        return Item::where('sku', $sku)->firstOrFail();
    }

    protected function level(string $sku, ?Site $site = null): StockLevel
    {
        return StockLevel::where('item_id', $this->item($sku)->id)->where('site_id', ($site ?? $this->northgate())->id)->firstOrFail();
    }

    /** Where a part sits at a site, by the shelf or container code. */
    protected function place(string $sku, string $code, ?Site $site = null): StockPlace
    {
        return $this->level($sku, $site)->places()->with('shelf', 'container')->get()->first(fn ($place) => $place->code() === $code)
            ?? $this->fail("{$sku} has no place at {$code}.");
    }
}
