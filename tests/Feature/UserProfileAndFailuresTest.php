<?php

namespace Tests\Feature;

use App\Livewire\Stock\CheckOut;
use App\Livewire\UserProfile;
use App\Livewire\Users;
use App\Models\Invitation;
use App\Models\User;
use App\Services\StockLedger;
use Livewire\Livewire;

class UserProfileAndFailuresTest extends StockTestCase
{
    /** Points mail at a port nothing listens on, so every send throws. */
    private function breakMail(): void
    {
        config([
            'mail.default' => 'broken',
            'mail.mailers.broken' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 2],
        ]);
    }

    public function test_only_admins_open_a_user_page(): void
    {
        $staff = $this->staff();

        $this->actingAs($this->manager());
        $this->get(route('users.show', $staff))->assertForbidden();

        // A different person in a fresh session, as after signing in.
        $this->flushSession();
        $this->actingAs($this->admin());
        $this->get(route('users.show', $staff))->assertOk()->assertSee($staff->name)->assertSee('Recent activity');
        $this->get(route('users'))->assertSee(route('users.show', $staff));
    }

    public function test_admin_changes_details_role_sites_and_alerts(): void
    {
        $staff = $this->staff();
        $this->actingAs($this->admin());

        Livewire::test(UserProfile::class, ['user' => $staff])
            ->call('openDetails')
            ->set('details.name', 'Sam Patel')
            ->set('details.email', 'admin@stockr.test')
            ->call('saveDetails')
            ->assertHasErrors('details.email')
            ->set('details.email', 'Sam.Patel@Example.test')
            ->call('saveDetails')
            ->assertHasNoErrors()
            ->call('setRole', 'manager')
            ->assertToast('is now Stock manager')
            ->call('openSites')
            ->set('access.all_sites', true)
            ->call('saveSites')
            ->call('toggleAlerts');

        $staff->refresh();
        $this->assertSame('Sam Patel', $staff->name);
        $this->assertSame('sam.patel@example.test', $staff->email);
        $this->assertSame('manager', $staff->role->value);
        $this->assertTrue($staff->all_sites);
        $this->assertFalse($staff->follows_alerts);
    }

    public function test_admin_resets_two_factor_and_requires_a_new_password(): void
    {
        $staff = $this->staff();
        $staff->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($this->admin());

        Livewire::test(UserProfile::class, ['user' => $staff])
            ->assertSee('Two-factor sign-in')
            ->call('resetTwoFactor')
            ->assertToast('Two-factor sign-in is reset')
            ->call('togglePasswordChange');

        $staff->refresh();
        $this->assertNull($staff->two_factor_secret);
        $this->assertNull($staff->two_factor_confirmed_at);
        $this->assertTrue($staff->password_change_required);
    }

    public function test_admin_cannot_demote_deactivate_or_delete_themselves(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(UserProfile::class, ['user' => $admin])->call('setRole', 'staff')->assertForbidden();
        Livewire::test(UserProfile::class, ['user' => $admin])->call('toggleActive')->assertForbidden();
        Livewire::test(UserProfile::class, ['user' => $admin])->call('deleteUser')->assertForbidden();

        $this->assertSame('admin', $admin->fresh()->role->value);
    }

    public function test_deleting_a_user_keeps_their_name_on_history(): void
    {
        $staff = $this->staff();
        app(StockLedger::class)->checkOut($this->northgate(), $staff, [$this->item('STO-S96-25')->id => 1], 'INC-9', null);
        $this->actingAs($this->admin());

        Livewire::test(UserProfile::class, ['user' => $staff])
            ->assertSee('SATA SSD 960GB')->assertSee('INC-9')
            ->call('deleteUser')
            ->assertRedirect(route('users'));

        $this->assertNull(User::find($staff->id));
    }

    public function test_a_failed_invite_email_keeps_the_invite_and_says_why(): void
    {
        $this->breakMail();
        $this->actingAs($this->admin());

        Livewire::test(Users::class)
            ->call('openInvite')
            ->set('invite.email', 'new.starter@example.test')
            ->call('sendInvite')
            ->assertHasNoErrors()
            ->assertToast('could not be sent')
            ->assertNotDispatched('toast', fn ($event, $params) => str_contains($params['message'] ?? '', 'Invite sent'));

        $this->assertTrue(Invitation::where('email', 'new.starter@example.test')->exists());
    }

    public function test_a_failed_password_reset_email_is_shown(): void
    {
        $this->breakMail();
        $this->actingAs($this->admin());

        Livewire::test(UserProfile::class, ['user' => $this->staff()])
            ->call('sendPasswordReset')
            ->assertToast('could not be sent');
    }

    public function test_stock_saves_and_a_failed_alert_email_is_shown(): void
    {
        $this->breakMail();
        $this->actingAs($this->staff());
        $fan = $this->item('CLG-F60-HS');

        Livewire::test(CheckOut::class)
            ->call('addItem', $fan->id, 3)
            ->set('reference', 'Rack R12')
            ->call('commitRun')
            ->assertHasNoErrors()
            ->assertToast('Checked out 3')
            ->assertToast('out of stock email');

        $this->assertSame(0, $this->level('CLG-F60-HS')->on_hand);
    }
}
