<?php

namespace Tests\Feature;

use App\Livewire\Items\Edit;
use App\Livewire\Items\Index;
use App\Livewire\Setup\Tags;
use App\Models\ApiKey;
use App\Models\Tag;
use Livewire\Livewire;

/** Tags kept in Setup, picked on items, shown and filtered on, and in the API. */
class TagsTest extends StockTestCase
{
    public function test_managers_add_edit_and_remove_tags(): void
    {
        $this->actingAs($this->manager());

        Livewire::test(Tags::class)
            ->call('openNew')
            ->set('form.name', 'Spares only')
            ->set('form.colour', 'amber')
            ->set('form.icon', 'flag')
            ->call('save')
            ->assertHasNoErrors();

        $tag = Tag::where('name', 'Spares only')->firstOrFail();
        $this->assertSame(['amber', 'flag'], [$tag->colour, $tag->icon]);

        $item = $this->item('STO-S96-25');
        $item->setTags([$tag->id]);

        Livewire::test(Tags::class)
            ->call('openEdit', $tag->id)
            ->set('form.icon', '')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertNull($tag->fresh()->icon);

        Livewire::test(Tags::class)->call('delete', $tag->id);
        $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
        $this->assertCount(0, $item->fresh()->tags);
    }

    public function test_tag_names_are_unique_and_colours_come_from_the_list(): void
    {
        Tag::create(['name' => 'Customer owned']);
        $this->actingAs($this->manager());

        Livewire::test(Tags::class)
            ->call('openNew')
            ->set('form.name', 'Customer owned')
            ->set('form.colour', 'neon')
            ->call('save')
            ->assertHasErrors(['form.name' => 'unique', 'form.colour']);
    }

    public function test_staff_cannot_manage_tags(): void
    {
        $this->actingAs($this->staff());

        $this->get('/setup/tags')->assertForbidden();
    }

    public function test_tags_are_picked_on_the_item_form_and_shown_on_the_item(): void
    {
        $spares = Tag::create(['name' => 'Spares only', 'colour' => 'amber']);
        $item = $this->item('STO-S96-25');
        $this->actingAs($this->admin());

        Livewire::test(Edit::class, ['item' => $item])
            ->set('form.tags', [(string) $spares->id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([$spares->id], $item->fresh()->tags->pluck('id')->all());
        $this->get("/items/{$item->id}")->assertSee('Spares only');
    }

    public function test_the_items_list_filters_by_tag(): void
    {
        $spares = Tag::create(['name' => 'Spares only']);
        $this->item('STO-S96-25')->setTags([$spares->id]);
        $this->actingAs($this->admin());

        Livewire::test(Index::class)
            ->set('tag', $spares->id)
            ->assertSee('STO-S96-25')
            ->assertDontSee('CLG-F60-HS');
    }

    public function test_duplicating_an_item_copies_its_tags(): void
    {
        $spares = Tag::create(['name' => 'Spares only']);
        $item = $this->item('STO-S96-25');
        $item->setTags([$spares->id]);

        $copy = $item->duplicate('Copy', $this->admin());

        $this->assertSame([$spares->id], $copy->tags->pluck('id')->all());
    }

    public function test_the_api_reads_and_sets_tags(): void
    {
        $spares = Tag::create(['name' => 'Spares only', 'colour' => 'amber', 'icon' => 'flag']);
        [, $secret] = ApiKey::issue('Parts sync', ['items:read', 'items:write'], $this->admin());
        $item = $this->item('STO-S96-25');
        $api = $this->withToken($secret)->withHeader('Accept', 'application/json');

        $api->getJson('/api/v1/tags')->assertOk()->assertJsonPath('data.0.name', 'Spares only');

        $this->travel(1)->minutes();
        $api->patchJson("/api/v1/items/{$item->id}", ['tags' => [$spares->id]])
            ->assertOk()
            ->assertJsonPath('data.tags.0.colour', 'amber');
        $this->assertTrue($item->fresh()->updated_at->isAfter(now()->subSeconds(5)));

        $api->patchJson("/api/v1/items/{$item->id}", ['tags' => [999999]])->assertUnprocessable();
        $api->patchJson("/api/v1/items/{$item->id}", ['tags' => []])->assertOk()->assertJsonPath('data.tags', []);
    }

    public function test_turning_tags_off_hides_them_everywhere(): void
    {
        $spares = Tag::create(['name' => 'Spares only']);
        $item = $this->item('STO-S96-25');
        $item->setTags([$spares->id]);
        config(['stockr.tags' => false]);
        $this->actingAs($this->admin());

        $this->get('/setup/tags')->assertNotFound();
        $this->get("/items/{$item->id}")->assertDontSee('Spares only');
        $this->get('/items')->assertDontSee('Tag: any');
        $this->get("/items/{$item->id}/edit")->assertDontSee('Manage tags');

        [, $secret] = ApiKey::issue('Parts sync', ['items:read'], $this->admin());
        $api = $this->withToken($secret)->withHeader('Accept', 'application/json');
        $api->getJson('/api/v1/tags')->assertNotFound();
        $this->assertArrayNotHasKey('tags', $api->getJson("/api/v1/items/{$item->id}")->json('data'));
    }
}
