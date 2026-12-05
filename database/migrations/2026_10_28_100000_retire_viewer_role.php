<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The Viewer role is gone: anyone who had it becomes Staff.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('role', 'viewer')->update(['role' => 'staff']);
        DB::table('invitations')->where('role', 'viewer')->update(['role' => 'staff']);
    }

    public function down(): void
    {
        // Nothing to restore: who was a viewer is not recorded.
    }
};
