<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cables and optics, kept apart from general items. A network part is one
 * distinct line (Cat6a 2m grey RJ45, SFP+ 10G SR Finisar) with a count on
 * any number of shelves.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The dropdown lists stock managers keep: cable kinds, connectors,
        // colours, optic form factors, speeds and reaches.
        Schema::create('network_options', function (Blueprint $table) {
            $table->id();
            $table->string('list');
            $table->string('name');
            $table->string('medium')->nullable();
            $table->timestamps();
            $table->unique(['list', 'name']);
        });

        Schema::create('network_parts', function (Blueprint $table) {
            $table->id();
            $table->string('category')->index();
            $table->foreignId('kind_id')->constrained('network_options')->restrictOnDelete();
            $table->decimal('length_m', 6, 2)->nullable();
            $table->foreignId('colour_id')->nullable()->constrained('network_options')->restrictOnDelete();
            $table->foreignId('connector_id')->nullable()->constrained('network_options')->restrictOnDelete();
            $table->foreignId('speed_id')->nullable()->constrained('network_options')->restrictOnDelete();
            $table->foreignId('reach_id')->nullable()->constrained('network_options')->restrictOnDelete();
            $table->foreignId('manufacturer_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('low_stock_at')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One count per part per shelf. A null shelf is loose stock on a mobile site.
        Schema::create('network_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_part_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shelf_id')->nullable()->constrained()->cascadeOnDelete();
            $table->integer('on_hand')->default(0);
            $table->timestamp('last_counted_at')->nullable();
            $table->timestamps();
            $table->unique(['network_part_id', 'site_id', 'shelf_id']);
        });

        Schema::create('network_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_part_id')->constrained()->cascadeOnDelete();
            $table->foreignId('network_stock_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('type');
            $table->integer('quantity');
            $table->integer('on_hand_after');
            $table->string('shelf_label');
            $table->foreignId('reverses_id')->nullable()->constrained('network_movements');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('network_movements');
        Schema::dropIfExists('network_stocks');
        Schema::dropIfExists('network_parts');
        Schema::dropIfExists('network_options');
    }
};
