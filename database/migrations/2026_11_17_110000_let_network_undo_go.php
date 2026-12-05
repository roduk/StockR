<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A cable or optic undo lets go of the change it undid when that is deleted
 * with its shelf or site. MySQL checks each row as it goes, so without this
 * deleting a shelf or site with undone history failed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('network_movements', function (Blueprint $table) {
            $table->dropForeign(['reverses_id']);
            $table->foreign('reverses_id')->references('id')->on('network_movements')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('network_movements', function (Blueprint $table) {
            $table->dropForeign(['reverses_id']);
            $table->foreign('reverses_id')->references('id')->on('network_movements');
        });
    }
};
