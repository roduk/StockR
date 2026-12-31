<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Item;
use App\Models\Movement;
use App\Models\StockLevel;

class ApiTest extends StockTestCase
{
    private ApiKey $key;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->key, $this->secret] = ApiKey::issue('Parts sync', array_keys(ApiKey::PERMISSIONS), $this->admin());
    }

    private function api(): self
    {
        return $this->withToken($this->secret)->withHeader('Accept', 'application/json');
    }

    private function onHand(string $sku): int
    {
        return (int) StockLevel::where(['item_id' => $this->item($sku)->id, 'site_id' => $this->northgate()->id])->value('on_hand');
    }

    public function test_wrong_or_missing_key_is_refused(): void
    {
        $this->withToken('stockr_not-a-key')->getJson('/api/v1/status')->assertUnauthorized();
        $this->getJson('/api/v1/status')->assertUnauthorized();
    }

    public function test_a_deleted_key_is_refused(): void
    {
        $this->key->delete();

        $this->api()->getJson('/api/v1/status')->assertUnauthorized();
    }

    public function test_only_a_hash_of_the_key_is_stored(): void
    {
        $this->assertStringStartsWith('stockr_', $this->secret);
        $this->assertDatabaseMissing('api_keys', ['hash' => $this->secret]);
        $this->assertSame(hash('sha256', $this->secret), $this->key->fresh()->hash);
    }

    public function test_status_names_the_key_and_what_it_may_do(): void
    {
        $this->key->grant(['items:read']);

        $response = $this->api()->getJson('/api/v1/status')
            ->assertOk()
            ->assertJsonPath('key.name', 'Parts sync')
            ->assertJsonPath('latestMovementId', null);

        $this->assertTrue($response->json('key.permissions')['items:read']);
        $this->assertFalse($response->json('key.permissions')['movements:write']);

        $this->assertNotNull($this->key->fresh()->last_used_at);
    }

    public function test_status_gives_the_latest_movement_to_a_key_that_may_read_them(): void
    {
        $this->key->grant(['movements:read']);
        $latest = (int) Movement::max('id');

        $this->assertGreaterThan(0, $latest);
        $this->api()->getJson('/api/v1/status')->assertOk()->assertJsonPath('latestMovementId', $latest);
    }

    public function test_a_denied_permission_is_refused(): void
    {
        $this->key->grant(['items:read']);

        $this->api()->getJson('/api/v1/items')->assertOk();
        $this->api()->postJson('/api/v1/items', ['name' => 'Fuse 10A'])->assertForbidden()->assertJsonPath('permission', 'items:write');
        $this->api()->getJson('/api/v1/sites')->assertForbidden();
        $this->api()->getJson('/api/v1/movements')->assertForbidden();
        $this->api()->postJson('/api/v1/movements', [])->assertForbidden();
    }

    public function test_the_old_maintaindc_routes_are_gone(): void
    {
        $this->api()->getJson('/api/maintaindc/v1/status')->assertNotFound();
    }

    public function test_sites_list_their_places(): void
    {
        $response = $this->api()->getJson('/api/v1/sites')->assertOk();

        $northgate = collect($response->json('data'))->firstWhere('name', 'Northgate DC');
        $this->assertNotEmpty($northgate['places']);
        $this->assertStringStartsWith('room-', $northgate['places'][0]['token']);

        $van = collect($response->json('data'))->firstWhere('name', 'Van 4 (field)');
        $this->assertTrue($van['isMobile']);
        $this->assertSame('loose', $van['places'][0]['token']);
    }

    public function test_items_page_includes_stock_per_site(): void
    {
        $response = $this->api()->getJson('/api/v1/items')->assertOk();

        $item = collect($response->json('data'))->firstWhere('sku', 'STO-S96-25');
        $this->assertSame(164, collect($item['stock'])->firstWhere('siteId', $this->northgate()->id)['onHand']);
        $this->assertArrayHasKey('updatedAt', $item);
    }

    public function test_items_can_be_limited_to_recent_changes(): void
    {
        $this->travel(1)->hours();
        $this->item('STO-S96-25')->update(['description' => 'Changed after the cursor']);

        $response = $this->api()->getJson('/api/v1/items?updatedSince='.urlencode(now()->subMinute()->toIso8601String()))->assertOk();

        $this->assertSame(['STO-S96-25'], collect($response->json('data'))->pluck('sku')->all());
    }

    public function test_one_item_can_be_read(): void
    {
        $item = $this->item('STO-S96-25');

        $this->api()->getJson("/api/v1/items/{$item->id}")->assertOk()->assertJsonPath('data.sku', 'STO-S96-25');
    }

    public function test_items_can_be_created_and_renamed(): void
    {
        $created = $this->api()->postJson('/api/v1/items', ['name' => 'V-belt SPA 1250', 'sku' => 'BLT-SPA-1250'])->assertCreated();
        $id = $created->json('data.id');
        $this->assertSame('Parts sync (API)', Item::find($id)->actorName());

        $this->api()->patchJson("/api/v1/items/{$id}", ['name' => 'V-belt SPA 1250 (Gates)'])
            ->assertOk()
            ->assertJsonPath('data.name', 'V-belt SPA 1250 (Gates)')
            ->assertJsonPath('data.sku', 'BLT-SPA-1250');
    }

    public function test_an_item_without_a_sku_gets_a_generated_one(): void
    {
        $this->api()->postJson('/api/v1/items', ['name' => 'Fuse 10A'])
            ->assertCreated()
            ->assertJsonPath('data.sku', fn ($sku) => filled($sku));
    }

    public function test_a_negative_movement_takes_stock_out_through_the_ledger(): void
    {
        $this->api()->postJson('/api/v1/movements', [
            'externalKey' => '01jpartssyncmovement0001',
            'itemId' => $this->item('STO-S96-25')->id,
            'siteId' => $this->northgate()->id,
            'quantity' => -4,
            'reference' => 'WO-1042',
            'note' => 'Used on WO-1042 by R. Okafor in the parts system.',
        ])->assertCreated()->assertJsonPath('data.quantity', -4)->assertJsonPath('data.userName', 'Parts sync (API)');

        $this->assertSame(160, $this->onHand('STO-S96-25'));
        $movement = Movement::latest('id')->first();
        $this->assertNull($movement->user_id);
        $this->assertSame('Parts sync (API)', $movement->actorShortName());
    }

    public function test_sending_the_same_movement_twice_counts_it_once(): void
    {
        $movement = [
            'externalKey' => '01jpartssyncmovement0002',
            'itemId' => $this->item('STO-S96-25')->id,
            'siteId' => $this->northgate()->id,
            'quantity' => 6,
        ];

        $first = $this->api()->postJson('/api/v1/movements', $movement)->assertCreated();
        $second = $this->api()->postJson('/api/v1/movements', $movement)->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(170, $this->onHand('STO-S96-25'));
    }

    public function test_taking_out_more_than_there_is_is_refused(): void
    {
        $this->api()->postJson('/api/v1/movements', [
            'externalKey' => '01jpartssyncmovement0003',
            'itemId' => $this->item('CLG-F60-HS')->id,
            'siteId' => $this->northgate()->id,
            'quantity' => -40,
        ])->assertUnprocessable();

        $this->assertSame(3, $this->onHand('CLG-F60-HS'));
    }

    public function test_movement_feed_pages_after_a_cursor(): void
    {
        $latest = (int) Movement::max('id');
        $this->api()->postJson('/api/v1/movements', [
            'externalKey' => '01jpartssyncmovement0004',
            'itemId' => $this->item('STO-S96-25')->id,
            'siteId' => $this->northgate()->id,
            'quantity' => 2,
        ]);

        $response = $this->api()->getJson("/api/v1/movements?after={$latest}")->assertOk();

        $this->assertCount(1, $response->json('data'));
        $this->assertSame('01jpartssyncmovement0004', $response->json('data.0.externalKey'));
        $this->assertFalse($response->json('hasMore'));
    }
}
