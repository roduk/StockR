<?php

namespace Tests\Feature;

use App\Livewire\ApiKeys;
use App\Models\ApiKey;
use Livewire\Livewire;

/** Admins make API keys, choose what each may do, and delete them. */
class ApiKeysTest extends StockTestCase
{
    public function test_a_new_key_is_shown_once_and_allows_only_what_was_chosen(): void
    {
        $this->actingAs($this->admin());

        $page = Livewire::test(ApiKeys::class)
            ->call('openNew')
            ->assertSet('access.items:read', 'deny')
            ->set('name', 'Parts sync')
            ->set('access.items:read', 'allow')
            ->set('access.movements:write', 'allow')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showSecret', true);

        $secret = $page->get('secret');
        $key = ApiKey::firstOrFail();
        $this->assertSame(['items:read', 'movements:write'], $key->permissions);
        $this->assertSame($key->id, ApiKey::findBySecret($secret)?->id);
        $this->assertSame($this->admin()->name, $key->actorName());

        $page->call('closeSecret')->assertSet('secret', null)->assertDontSee($secret);
    }

    public function test_a_key_can_be_renamed_and_its_permissions_changed(): void
    {
        [$key] = ApiKey::issue('Old name', ['items:read'], $this->admin());
        $this->actingAs($this->admin());

        Livewire::test(ApiKeys::class)
            ->call('openEdit', $key->id)
            ->assertSet('access.items:read', 'allow')
            ->set('name', 'Parts sync')
            ->set('access.items:read', 'deny')
            ->set('access.sites:read', 'allow')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showSecret', false);

        $key->refresh();
        $this->assertSame('Parts sync', $key->name);
        $this->assertSame(['sites:read'], $key->permissions);
    }

    public function test_names_are_required_and_unique(): void
    {
        ApiKey::issue('Parts sync', [], $this->admin());
        $this->actingAs($this->admin());

        Livewire::test(ApiKeys::class)
            ->call('openNew')
            ->set('name', ' ')
            ->call('save')
            ->assertHasErrors('name')
            ->set('name', 'Parts sync')
            ->call('save')
            ->assertHasErrors(['name' => 'unique']);
    }

    public function test_a_deleted_key_stops_working(): void
    {
        [$key, $secret] = ApiKey::issue('Parts sync', array_keys(ApiKey::PERMISSIONS), $this->admin());
        $this->actingAs($this->admin());

        Livewire::test(ApiKeys::class)->call('delete', $key->id);

        $this->assertNull(ApiKey::findBySecret($secret));
    }

    public function test_only_admins_manage_keys(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(ApiKeys::class)->assertForbidden();
    }
}
