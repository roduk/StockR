<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Invitation;
use App\Models\User;
use LdapRecord\Laravel\Testing\DirectoryEmulator;
use LdapRecord\Models\Entry;
use LdapRecord\Testing\ConnectionFake;

/** STOCKR_AUTH=ldap: the directory checks passwords, StockR keeps roles and sites. */
class DirectorySignInTest extends StockTestCase
{
    private ConnectionFake $directory;

    protected function setUp(): void
    {
        parent::setUp();
        config(['stockr.auth' => 'ldap', 'stockr.ldap.auto_create' => false]);
        $this->directory = DirectoryEmulator::setup('default');
    }

    protected function tearDown(): void
    {
        DirectoryEmulator::tearDown();
        parent::tearDown();
    }

    private function person(string $uid, string $name, string $mail): Entry
    {
        $entry = (new Entry)->inside('dc=local,dc=com');
        $entry->setDn("uid={$uid},dc=local,dc=com");
        $entry->fill(['objectclass' => ['top', 'inetOrgPerson'], 'uid' => $uid, 'cn' => $name, 'mail' => $mail])->save();

        return $entry;
    }

    public function test_a_directory_account_signs_in_to_the_matching_stockr_account(): void
    {
        $staff = $this->staff();
        $this->directory->actingAs($this->person('jdoe', 'Jo Doe', $staff->email));

        $this->post('/login', ['email' => 'jdoe', 'password' => 'directory-password'])->assertRedirect('/');

        $this->assertAuthenticatedAs($staff);
        $this->assertSame('Jo Doe', $staff->fresh()->name);
    }

    public function test_a_wrong_directory_password_is_refused(): void
    {
        $this->person('jdoe', 'Jo Doe', $this->staff()->email);

        $this->post('/login', ['email' => 'jdoe', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_local_passwords_do_not_work_in_directory_mode(): void
    {
        $this->post('/login', ['email' => 'admin@stockr.test', 'password' => 'test-admin-password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_an_open_invite_becomes_the_account_on_first_sign_in(): void
    {
        Invitation::create([
            'email' => 'sam@example.test', 'role' => Role::Manager, 'all_sites' => false,
            'site_ids' => [$this->northgate()->id], 'token' => hash('sha256', 'x'), 'invited_by' => $this->admin()->id, 'expires_at' => now()->addDays(7),
        ]);
        $this->directory->actingAs($this->person('sam', 'Sam Ray', 'Sam@Example.test'));

        $this->post('/login', ['email' => 'sam', 'password' => 'secret'])->assertRedirect('/');

        $user = User::where('email', 'sam@example.test')->firstOrFail();
        $this->assertSame(Role::Manager, $user->role);
        $this->assertSame($this->northgate()->id, $user->workingSite()->id);
        $this->assertNotNull(Invitation::where('email', 'sam@example.test')->value('accepted_at'));
    }

    public function test_no_account_and_no_invite_is_explained(): void
    {
        $this->directory->actingAs($this->person('kim', 'Kim Wu', 'kim@example.test'));

        $this->post('/login', ['email' => 'kim', 'password' => 'secret'])
            ->assertSessionHasErrors(['email' => 'Your directory sign-in worked, but StockR has no account for kim@example.test. Ask an admin to invite you.']);
        $this->assertGuest();
    }

    public function test_auto_create_makes_staff_with_no_sites(): void
    {
        config(['stockr.ldap.auto_create' => true]);
        $this->directory->actingAs($this->person('kim', 'Kim Wu', 'kim@example.test'));

        $this->post('/login', ['email' => 'kim@example.test', 'password' => 'secret'])->assertRedirect('/');

        $user = User::where('email', 'kim@example.test')->firstOrFail();
        $this->assertSame(Role::Staff, $user->role);
        $this->assertCount(0, $user->sites);
    }

    public function test_sign_in_page_and_account_page_follow_the_mode(): void
    {
        $this->get('/login')->assertSee('Username or email')->assertDontSee('Forgot password?');
        $this->actingAs($this->staff())->get('/account')->assertSee('Your password belongs to the directory')->assertDontSee('Change password');
    }
}
