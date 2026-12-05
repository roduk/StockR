<?php

namespace Tests\Feature;

use App\Models\Movement;
use App\Models\StockLevel;

class MaintainDcApiTest extends StockTestCase
{
    private const KEY = 'test-link-key';

    protected function setUp(): void
    {
        parent::setUp();
        config(['maintaindc.key' => self::KEY, 'maintaindc.user' => 'admin@stockr.test']);
    }

    private function api(): self
    {
        return $this->withToken(self::KEY)->withHeader('Accept', 'application/json');
    }

    private function onHand(string $sku): int
    {
        return (int) StockLevel::where(['item_id' => $this->item($sku)->id, 'site_id' => $this->northgate()->id])->value('on_hand');
    }

    public function test_wrong_key_is_refused(): void
    {
        $this->withToken('not-the-key')->getJson('/api/maintaindc/v1/status')->assertUnauthorized();
        $this->getJson('/api/maintaindc/v1/status')->assertUnauthorized();
    }

    public function test_link_is_off_without_a_key(): void
    {
        config(['maintaindc.key' => '']);

        $this->withToken('')->getJson('/api/maintaindc/v1/status')->assertStatus(503);
    }

    public function test_link_needs_an_active_user_to_record_changes_under(): void
    {
        config(['maintaindc.user' => 'nobody@stockr.test']);

        $this->api()->getJson('/api/maintaindc/v1/status')->assertStatus(503);
    }

    public function test_status_lists_sites_with_their_places(): void
    {
        $response = $this->api()->getJson('/api/maintaindc/v1/status')->assertOk();

        $northgate = collect($response->json('sites'))->firstWhere('name', 'Northgate DC');
        $this->assertNotEmpty($northgate['places']);
        $this->assertStringStartsWith('room-', $northgate['places'][0]['token']);

        $van = collect($response->json('sites'))->firstWhere('name', 'Van 4 (field)');
        $this->assertSame('loose', $van['places'][0]['token']);
        $this->assertSame((int) Movement::max('id'), $response->json('latestMovementId'));
    }

    public function test_items_page_includes_stock_per_site(): void
    {
        $response = $this->api()->getJson('/api/maintaindc/v1/items')->assertOk();

        $item = collect($response->json('data'))->firstWhere('sku', 'STO-S96-25');
        $this->assertSame(164, collect($item['stock'])->firstWhere('siteId', $this->northgate()->id)['onHand']);
        $this->assertArrayHasKey('updatedAt', $item);
    }

    public function test_items_can_be_limited_to_recent_changes(): void
    {
        $this->travel(1)->hours();
        $this->item('STO-S96-25')->update(['description' => 'Changed after the cursor']);

        $response = $this->api()->getJson('/api/maintaindc/v1/items?updatedSince='.urlencode(now()->subMinute()->toIso8601String()))->assertOk();

        $this->assertSame(['STO-S96-25'], collect($response->json('data'))->pluck('sku')->all());
    }

    public function test_items_can_be_created_and_renamed(): void
    {
        $created = $this->api()->postJson('/api/maintaindc/v1/items', ['name' => 'V-belt SPA 1250', 'sku' => 'BLT-SPA-1250'])->assertCreated();
        $id = $created->json('data.id');

        $this->api()->patchJson("/api/maintaindc/v1/items/{$id}", ['name' => 'V-belt SPA 1250 (Gates)'])
            ->assertOk()
            ->assertJsonPath('data.name', 'V-belt SPA 1250 (Gates)')
            ->assertJsonPath('data.sku', 'BLT-SPA-1250');
    }

    public function test_an_item_without_a_sku_gets_a_generated_one(): void
    {
        $this->api()->postJson('/api/maintaindc/v1/items', ['name' => 'Fuse 10A'])
            ->assertCreated()
            ->assertJsonPath('data.sku', fn ($sku) => filled($sku));
    }

    public function test_a_negative_movement_takes_stock_out_through_the_ledger(): void
    {
        $this->api()->postJson('/api/maintaindc/v1/movements', [
            'externalKey' => '01jmaintaindcmovement0001',
            'itemId' => $this->item('STO-S96-25')->id,
            'siteId' => $this->northgate()->id,
            'quantity' => -4,
            'reference' => 'WO-1042',
            'note' => 'Used on WO-1042 by R. Okafor in MaintainDC.',
        ])->assertCreated()->assertJsonPath('data.quantity', -4)->assertJsonPath('data.userName', $this->admin()->name);

        $this->assertSame(160, $this->onHand('STO-S96-25'));
    }

    public function test_sending_the_same_movement_twice_counts_it_once(): void
    {
        $movement = [
            'externalKey' => '01jmaintaindcmovement0002',
            'itemId' => $this->item('STO-S96-25')->id,
            'siteId' => $this->northgate()->id,
            'quantity' => 6,
        ];

        $first = $this->api()->postJson('/api/maintaindc/v1/movements', $movement)->assertCreated();
        $second = $this->api()->postJson('/api/maintaindc/v1/movements', $movement)->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(170, $this->onHand('STO-S96-25'));
    }

    public function test_taking_out_more_than_there_is_is_refused(): void
    {
        $this->api()->postJson('/api/maintaindc/v1/movements', [
            'externalKey' => '01jmaintaindcmovement0003',
            'itemId' => $this->item('CLG-F60-HS')->id,
            'siteId' => $this->northgate()->id,
            'quantity' => -40,
        ])->assertUnprocessable();

        $this->assertSame(3, $this->onHand('CLG-F60-HS'));
    }

    public function test_movement_feed_pages_after_a_cursor(): void
    {
        $latest = (int) Movement::max('id');
        $this->api()->postJson('/api/maintaindc/v1/movements', [
            'externalKey' => '01jmaintaindcmovement0004',
            'itemId' => $this->item('STO-S96-25')->id,
            'siteId' => $this->northgate()->id,
            'quantity' => 2,
        ]);

        $response = $this->api()->getJson("/api/maintaindc/v1/movements?after={$latest}")->assertOk();

        $this->assertCount(1, $response->json('data'));
        $this->assertSame('01jmaintaindcmovement0004', $response->json('data.0.externalKey'));
        $this->assertFalse($response->json('hasMore'));
    }
}
