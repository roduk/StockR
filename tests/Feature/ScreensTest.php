<?php

namespace Tests\Feature;

/** Every screen renders for the roles that may see it, and refuses the rest. */
class ScreensTest extends StockTestCase
{
    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Use your work account.');
    }

    public function test_admin_sees_every_screen(): void
    {
        $this->actingAs($this->admin());
        $item = $this->item('STO-S96-25');

        foreach (['/', '/items', "/items/{$item->id}", '/items/new', "/items/{$item->id}/edit", '/check-in', '/check-out', '/stock-check', '/movements', '/low-stock', '/locations', '/users', '/api-keys', '/account', '/setup/types', '/setup/fields', '/setup/manufacturers', '/setup/tags', '/setup/network', '/cables', '/optics', "/labels?items={$item->id}"] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_stock_manager_configures_but_does_not_administer(): void
    {
        $this->actingAs($this->manager());

        $this->get('/setup/types')->assertOk();
        $this->get('/setup/fields')->assertOk();
        $this->get('/setup/manufacturers')->assertOk();
        $this->get('/setup/network')->assertOk();
        $this->get('/users')->assertForbidden();
        $this->get('/locations')->assertForbidden();
        $this->get('/api-keys')->assertForbidden();
    }

    public function test_staff_moves_and_checks_stock_but_cannot_configure(): void
    {
        $this->actingAs($this->staff());

        $this->get('/check-in')->assertOk();
        $this->get('/stock-check')->assertOk();
        $this->get('/setup/types')->assertForbidden();
        $this->get('/users')->assertForbidden();
    }

    public function test_staff_add_and_edit_items(): void
    {
        $this->actingAs($this->staff());
        $item = $this->item('STO-S96-25');

        $this->get('/items')->assertOk()->assertSee('New item');
        $this->get('/items/new')->assertOk();
        $this->get("/items/{$item->id}/edit")->assertOk();
        $this->get('/setup/fields')->assertForbidden();
    }

    public function test_item_page_leads_with_in_stock_and_custom_fields(): void
    {
        $this->actingAs($this->staff())
            ->get('/items/'.$this->item('STO-S96-25')->id)
            ->assertSeeInOrder(['SATA SSD 960GB 2.5in', 'In stock', 'Stock locations', 'Northgate DC', '164'])
            ->assertSee('Interface')
            ->assertSee('SATA')
            ->assertSee('Samsung')
            ->assertDontSee('Allocated')
            ->assertDontSee('30-day usage');
    }

    public function test_item_page_breaks_stock_down_by_site_and_place(): void
    {
        $this->actingAs($this->staff())
            ->get('/items/'.$this->item('STO-S96-25')->id)
            ->assertSeeInOrder([
                'Stock locations',
                'Northgate DC', '164', 'B-03-1', '144', 'C-03', '20',
                'Southbank DC', '34',
                'Van 4 (field)', '14',
                'All sites', '212',
            ]);

        $this->actingAs($this->staff())
            ->get('/items/'.$this->item('PWR-16-PL')->id)
            ->assertSee('Stock locations')
            ->assertDontSee('All sites');
    }

    public function test_dashboard_counts_low_and_out_of_stock(): void
    {
        $this->actingAs($this->staff())
            ->get('/')
            ->assertSee('Needs attention')
            ->assertSee('DDR5 64GB RDIMM 4800')
            ->assertSee('Out of stock')
            ->assertDontSee('purchase order');
    }

    public function test_csv_export_includes_custom_fields(): void
    {
        $csv = $this->actingAs($this->staff())->get('/exports/items.csv?view=out')->streamedContent();

        $this->assertStringContainsString('interface', strtok($csv, "\n"));
        $this->assertStringContainsString('MEM-D5-64R', $csv);
        $this->assertStringNotContainsString('STO-S96-25', $csv);
    }

    public function test_password_reset_request_reads_the_same_for_unknown_addresses(): void
    {
        $this->post('/forgot-password', ['email' => 'nobody@example.test'])->assertSessionHas('status', 'sent');
        $this->post('/forgot-password', ['email' => 'admin@stockr.test'])->assertSessionHas('status', 'sent');
    }

    public function test_an_unknown_items_sort_or_view_falls_back_to_the_default(): void
    {
        $this->actingAs($this->admin())->get('/items?sort=bogus&view=bogus')->assertOk()->assertSee('Sort: name, A to Z');
    }
}
