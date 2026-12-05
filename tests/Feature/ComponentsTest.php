<?php

namespace Tests\Feature;

use App\Livewire\Account;
use App\Livewire\Auth\AcceptInvite;
use App\Livewire\Items\Index;
use App\Livewire\Locations;
use App\Livewire\LowStock;
use App\Livewire\SiteSwitcher;
use App\Livewire\Stock\CheckIn;
use App\Livewire\Stock\CheckOut;
use App\Livewire\StockCheck;
use App\Livewire\Users;
use App\Mail\InviteMail;
use App\Models\Invitation;
use App\Models\Shelf;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

class ComponentsTest extends StockTestCase
{
    public function test_check_in_scans_and_saves(): void
    {
        $this->actingAs($this->staff());
        $blank = $this->item('MNT-B1U-TL');

        Livewire::test(CheckIn::class)
            ->set('scan', '5 012345 880037')
            ->call('scanned')
            ->call('step', $blank->id, 59)
            ->set('reference', 'Rittal delivery')
            ->call('commitRun')
            ->assertSet('lines', [])
            ->assertToast('Checked in 60 units');

        $this->assertSame(236, $this->level('MNT-B1U-TL')->on_hand);
    }

    public function test_check_out_blocks_more_than_in_stock_until_reduced(): void
    {
        $this->actingAs($this->staff());
        $fan = $this->item('CLG-F60-HS');

        $run = Livewire::test(CheckOut::class)
            ->call('addItem', $fan->id, 4)
            ->assertSeeHtml('Currently <b>3</b> of <b>Fan module 60mm, hot-swap</b> are in stock.')
            ->call('commitRun')
            ->assertHasErrors('lines');

        $run->call('reduce', $fan->id)->call('commitRun')->assertHasNoErrors();
        $this->assertSame(0, $this->level('CLG-F60-HS')->on_hand);
    }

    public function test_only_admins_undo_the_last_save(): void
    {
        $this->actingAs($this->staff());

        Livewire::test(CheckIn::class)
            ->call('addItem', $this->item('STO-S96-25')->id, 6)
            ->call('commitRun')
            ->call('undo')
            ->assertForbidden();
        $this->assertSame(170, $this->level('STO-S96-25')->on_hand);

        $this->actingAs($this->admin());
        Livewire::test(CheckIn::class)
            ->call('undo')
            ->assertToast('Undone');

        // 144 on B-03-1 and 20 on C-03.
        $this->assertSame(164, $this->level('STO-S96-25')->on_hand);
    }

    public function test_stock_check_counts_a_shelf_and_places_found_parts(): void
    {
        $this->actingAs($this->staff());
        $shelf = Shelf::where('code', 'C-02')->first();
        $blank = $this->place('MNT-B1U-TL', 'C-02-2');
        $hdd = $this->item('STO-H12-35');

        Livewire::test(StockCheck::class)
            ->set('code', 'c-02-2')
            ->call('open')
            ->assertSet('shelf', $shelf->id)
            ->assertSet("counts.{$blank->id}", '176')
            ->set("counts.{$blank->id}", '164')
            ->assertSee('−12')
            ->call('addFound', $hdd->id)
            ->set("found.{$hdd->id}", '2')
            ->call('save')
            ->assertHasNoErrors()
            ->assertToast('Shelf C-02 checked: 4 lines, 2 counts corrected.');

        $this->assertSame(164, $blank->fresh()->on_hand);
        $this->assertSame(164, $this->level('MNT-B1U-TL')->on_hand);
        // The drive found here gets a second place; its 9 on B-03-3 stay.
        $this->assertSame(2, $this->place('STO-H12-35', 'C-02')->on_hand);
        $this->assertSame(11, $this->level('STO-H12-35')->on_hand);
        $this->assertTrue($shelf->fresh()->last_counted_at->isToday());
    }

    public function test_stock_check_rejects_unknown_labels(): void
    {
        $this->actingAs($this->staff());

        Livewire::test(StockCheck::class)->set('code', 'Z-99')->call('open')->assertHasErrors('code');
    }

    public function test_items_filters_and_bulk_low_stock_level(): void
    {
        $this->actingAs($this->staff());
        $rail = $this->item('MNT-R1U-SQ');

        Livewire::test(Index::class)
            ->set('view', 'out')
            ->assertSee('DDR5 64GB RDIMM 4800')
            ->assertDontSee('DDR4 32GB RDIMM 3200')
            ->set('view', 'all')
            ->set('selected', [$rail->id])
            ->call('openRules')
            ->set('lowStockAt', '12')
            ->call('saveRules')
            ->assertHasNoErrors();

        $this->assertSame(12, $this->level('MNT-R1U-SQ')->low_stock_at);
    }

    public function test_alert_rules_are_admin_only(): void
    {
        $this->actingAs($this->manager());
        Livewire::test(LowStock::class)->call('openRules')->assertForbidden();

        $this->actingAs($this->admin());
        Livewire::test(LowStock::class)->call('openRules')->set('rules.digest_time', '06:30')->call('saveRules')->assertHasNoErrors();
        $this->assertSame('06:30', $this->northgate()->fresh()->digest_time);
    }

    public function test_locations_can_be_added(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(Locations::class)
            ->call('openCreate', 'site')
            ->set('create.name', 'Van 7 (field)')
            ->set('create.mobile', true)
            ->call('saveCreate')
            ->assertHasNoErrors();

        $this->assertTrue(Site::where('name', 'Van 7 (field)')->value('is_mobile'));
    }

    public function test_invite_then_accept_creates_a_stock_manager(): void
    {
        Mail::fake();
        $this->actingAs($this->admin());

        Livewire::test(Users::class)
            ->call('openInvite')
            ->set('invite.email', 'new.starter@example.test')
            ->set('invite.role', 'manager')
            ->call('sendInvite')
            ->assertHasNoErrors();

        $token = null;
        Mail::assertSent(InviteMail::class, function ($mail) use (&$token) {
            $token = $mail->token;

            return $mail->hasTo('new.starter@example.test');
        });

        auth()->logout();
        Livewire::test(AcceptInvite::class, ['token' => $token])
            ->set('name', 'New Starter')
            ->set('password', 'a-long-test-password')
            ->call('accept')
            ->assertRedirect(route('dashboard'));

        $user = User::where('email', 'new.starter@example.test')->firstOrFail();
        $this->assertSame('manager', $user->role->value);
        $this->assertNotNull(Invitation::where('email', $user->email)->value('accepted_at'));
    }

    public function test_admin_cannot_demote_themself(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(Users::class)->call('setRole', $admin->id, 'staff')->assertForbidden();
    }

    public function test_site_switcher_only_offers_assigned_sites(): void
    {
        $this->actingAs($this->staff());

        Livewire::test(SiteSwitcher::class)->call('switchTo', Site::where('name', 'Southbank DC')->value('id'))->assertForbidden();
    }

    public function test_changing_password_clears_the_first_sign_in_flag(): void
    {
        $user = $this->staff();
        $user->update(['password_change_required' => true]);
        $this->actingAs($user);

        Livewire::test(Account::class)
            ->set('currentPassword', 'wrong')
            ->set('password', 'another-long-password')
            ->set('passwordConfirmation', 'another-long-password')
            ->call('savePassword')
            ->assertHasErrors('currentPassword')
            ->set('currentPassword', 'password')
            ->call('savePassword')
            ->assertHasNoErrors();

        $this->assertFalse($user->fresh()->password_change_required);
    }
}
