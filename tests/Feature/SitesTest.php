<?php

namespace Tests\Feature;

use App\Livewire\Locations;
use App\Models\NetworkStock;
use App\Models\Site;
use App\Models\StockLevel;
use Livewire\Livewire;

class SitesTest extends StockTestCase
{
    private function site(string $name): Site
    {
        return Site::where('name', $name)->firstOrFail();
    }

    public function test_admin_renames_a_site(): void
    {
        $this->actingAs($this->admin());
        $site = $this->site('Southbank DC');

        Livewire::test(Locations::class, ['site' => $site->id])
            ->call('openSite')
            ->assertSet('siteForm.name', 'Southbank DC')
            ->set('siteForm.name', 'Southbank Hall')
            ->set('siteForm.city', '')
            ->call('saveSite')
            ->assertHasNoErrors();

        $this->assertSame('Southbank Hall', $site->fresh()->name);
        $this->assertNull($site->fresh()->city);
    }

    public function test_a_site_pencil_chooses_that_site_and_edits_it(): void
    {
        $this->actingAs($this->admin());
        $site = $this->site('Southbank DC');

        Livewire::test(Locations::class)
            ->assertSee('Edit site Southbank DC')
            ->call('openSite', $site->id)
            ->assertSet('site', $site->id)
            ->assertSet('siteForm.name', 'Southbank DC')
            ->set('siteForm.name', 'Southbank Hall')
            ->call('saveSite')
            ->assertHasNoErrors();

        $this->assertSame('Southbank Hall', $site->fresh()->name);
    }

    public function test_site_names_stay_unique(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(Locations::class, ['site' => $this->site('Southbank DC')->id])
            ->call('openSite')
            ->set('siteForm.name', 'Northgate DC')
            ->call('saveSite')
            ->assertHasErrors('siteForm.name');
    }

    public function test_a_site_with_rooms_cannot_become_mobile(): void
    {
        $this->actingAs($this->admin());
        $site = $this->site('Northgate DC');

        Livewire::test(Locations::class, ['site' => $site->id])
            ->call('openSite')
            ->set('siteForm.mobile', true)
            ->call('saveSite');

        $this->assertFalse($site->fresh()->is_mobile);
    }

    public function test_a_site_holding_stock_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin());
        $site = $this->site('Northgate DC');

        Livewire::test(Locations::class, ['site' => $site->id])
            ->call('openSite')
            ->assertSee('Check out its stock before deleting it')
            ->call('deleteSite')
            ->assertHasErrors('siteForm.delete');

        $this->assertNotNull($site->fresh());
    }

    public function test_a_site_with_cables_or_optics_on_its_shelves_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin());
        $site = $this->site('Southbank DC');
        StockLevel::where('site_id', $site->id)->delete();

        Livewire::test(Locations::class, ['site' => $site->id])
            ->call('openSite')
            ->assertSee('cables and optics on its shelves')
            ->call('deleteSite')
            ->assertHasErrors('siteForm.delete');

        $this->assertNotNull($site->fresh());
    }

    public function test_an_empty_site_is_deleted_and_working_sites_move_on(): void
    {
        $admin = $this->admin();
        $site = $this->site('Southbank DC');
        StockLevel::where('site_id', $site->id)->delete();
        NetworkStock::where('site_id', $site->id)->delete();
        $admin->forceFill(['current_site_id' => $site->id])->save();
        $this->actingAs($admin);

        Livewire::test(Locations::class, ['site' => $site->id])
            ->call('openSite')
            ->call('deleteSite')
            ->assertHasNoErrors();

        $this->assertNull(Site::find($site->id));
        $this->assertNotSame($site->id, $admin->fresh()->workingSite()->id);
    }

    public function test_the_only_site_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin());
        $keep = $this->site('Van 4 (field)');
        StockLevel::where('site_id', $keep->id)->delete();
        NetworkStock::where('site_id', $keep->id)->delete();
        Site::whereKeyNot($keep->id)->each(fn (Site $site) => $site->delete());

        Livewire::test(Locations::class, ['site' => $keep->id])
            ->call('deleteSite')
            ->assertHasErrors('siteForm.delete');

        $this->assertNotNull($keep->fresh());
    }
}
