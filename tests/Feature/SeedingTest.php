<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Item;
use App\Models\NetworkPart;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** A fresh install holds one site and one admin, nothing else. */
class SeedingTest extends TestCase
{
    use RefreshDatabase;

    /** Other test classes leave demo data in the shared database; start each test empty. */
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['network_movements', 'network_stocks', 'network_parts', 'network_options', 'movements', 'stock_levels', 'custom_field_values', 'item_photos', 'items', 'item_type_fields', 'custom_fields', 'item_types', 'manufacturers', 'containers', 'shelves', 'rooms', 'site_user', 'invitations', 'users', 'sites'] as $table) {
            DB::table($table)->delete();
        }
    }

    public function test_default_seed_creates_only_the_admin_and_site(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::count());
        $this->assertSame(1, Site::count());
        $this->assertSame(0, Item::count());
        $this->assertSame(0, NetworkPart::count());

        $admin = User::first();
        $this->assertSame(Role::Admin, $admin->role);
        $this->assertSame('admin@stockr.test', $admin->email);
        $this->assertTrue(Hash::check('test-admin-password', $admin->password));
        $this->assertFalse($admin->password_change_required);
    }

    public function test_generated_password_must_be_changed_first(): void
    {
        config(['stockr.initial.password' => null]);
        $this->seed(DatabaseSeeder::class);
        $admin = User::first();

        $this->assertTrue($admin->password_change_required);
        $this->actingAs($admin)->get('/items')->assertRedirect('/account');
        $this->actingAs($admin)->get('/account')->assertOk()->assertSee('Choose your own password to continue');
    }

    public function test_seeding_twice_adds_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::count());
    }
}
