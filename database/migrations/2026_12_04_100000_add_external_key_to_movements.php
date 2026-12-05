<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** MaintainDC's id for a stock change it sent, so a retried send is recognised instead of counted twice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movements', function (Blueprint $table) {
            $table->string('external_key', 64)->nullable()->unique()->after('reverses_id');
        });
    }

    public function down(): void
    {
        Schema::table('movements', function (Blueprint $table) {
            $table->dropUnique(['external_key']);
            $table->dropColumn('external_key');
        });
    }
};
