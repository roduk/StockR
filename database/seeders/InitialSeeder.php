<?php

namespace Database\Seeders;

use App\Auth\AuthMode;
use App\Enums\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The only data a fresh install needs: one site and one admin. Values come
 * from STOCKR_* in .env. With no password set, one is generated, printed
 * once, and must be changed at first sign-in. With STOCKR_AUTH=ldap the
 * admin signs in with the directory account that has STOCKR_ADMIN_EMAIL.
 */
class InitialSeeder extends Seeder
{
    public function run(): void
    {
        if (User::exists()) {
            $this->command?->info('Users already exist; initial seed skipped.');

            return;
        }

        $site = Site::firstOrCreate(['name' => config('stockr.initial.site')]);
        $directory = AuthMode::ldap();
        $password = $directory ? Str::password(40) : config('stockr.initial.password');
        $generated = ! $directory && blank($password);
        $password = $generated ? Str::password(16, symbols: false) : $password;

        User::create([
            'name' => config('stockr.initial.name'),
            'email' => config('stockr.initial.email'),
            'password' => $password,
            'role' => Role::Admin,
            'all_sites' => true,
            'current_site_id' => $site->id,
            'email_verified_at' => now(),
            'password_change_required' => $generated,
        ]);

        $this->command?->info("Site \"{$site->name}\" and admin ".config('stockr.initial.email').' created.');

        if ($directory) {
            $this->command?->info('Sign in with the directory account whose email is '.config('stockr.initial.email').'.');
        } elseif ($generated) {
            $this->command?->warn("Admin password (shown once, change it at first sign-in): {$password}");
        }
    }
}
