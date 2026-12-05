<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock can sit straight in a room, with no shelf or container. Only those
 * places carry a room; a shelf or container place finds its room through
 * the shelf.
 *
 * An undo now lets go of the movement it undid when that is deleted, so an
 * item or site with undone movements can be deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_places', function (Blueprint $table) {
            $table->foreignId('room_id')->nullable()->after('stock_level_id')->constrained()->cascadeOnDelete();
        });

        Schema::table('stock_levels', function (Blueprint $table) {
            $table->foreignId('room_id')->nullable()->after('site_id')->constrained()->nullOnDelete();
        });

        Schema::table('movements', function (Blueprint $table) {
            $table->dropForeign(['reverses_id']);
            $table->foreign('reverses_id')->references('id')->on('movements')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('movements', function (Blueprint $table) {
            $table->dropForeign(['reverses_id']);
            $table->foreign('reverses_id')->references('id')->on('movements');
        });
        Schema::table('stock_levels', fn (Blueprint $table) => $table->dropConstrainedForeignId('room_id'));
        Schema::table('stock_places', fn (Blueprint $table) => $table->dropConstrainedForeignId('room_id'));
    }
};
