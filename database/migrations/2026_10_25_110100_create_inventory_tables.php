<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('item_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        // The field library. Name and type are fixed once created, as in HaloPSA.
        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('label');
            $table->string('type');
            $table->string('input_type')->nullable();
            $table->json('options')->nullable();
            $table->string('display')->default('dropdown');
            $table->string('summary')->nullable();
            $table->string('hint')->nullable();
            $table->string('hint_display')->default('placeholder');
            $table->text('default_value')->nullable();
            $table->unsignedSmallInteger('max_length')->nullable();
            $table->timestamps();
        });

        // A type's field list: which library fields it uses, in order, with per-type rules.
        Schema::create('item_type_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('custom_field_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('label_override')->nullable();
            $table->string('hint_override')->nullable();
            $table->boolean('mandatory')->default(false);
            $table->boolean('unique_per_type')->default(false);
            $table->boolean('hidden_if_empty')->default(false);
            $table->foreignId('visible_when_field_id')->nullable()->constrained('custom_fields')->nullOnDelete();
            $table->string('visible_when_operator')->nullable();
            $table->string('visible_when_value')->nullable();
            $table->timestamps();
            $table->unique(['item_type_id', 'custom_field_id']);
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sku')->unique();
            $table->foreignId('item_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('manufacturer_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description')->nullable();
            $table->string('tracking')->default('quantity');
            $table->string('barcode')->nullable()->index();
            $table->string('thumb_label', 24)->nullable();
            $table->unsignedInteger('low_stock_at')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One row per value, so any number of fields can be added without schema changes.
        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('custom_field_id')->constrained()->cascadeOnDelete();
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['item_id', 'custom_field_id']);
        });

        Schema::create('item_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('label')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // One storage point per item per site, carrying that site's low stock level.
        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shelf_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('container_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('on_hand')->default(0);
            $table->unsignedInteger('low_stock_at')->default(0);
            $table->timestamp('last_counted_at')->nullable();
            $table->timestamps();
            $table->unique(['item_id', 'site_id']);
        });

        Schema::create('movements', function (Blueprint $table) {
            $table->id();
            $table->uuid('batch');
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_level_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('type');
            $table->integer('quantity');
            $table->integer('on_hand_after');
            $table->string('from_label')->nullable();
            $table->string('to_label')->nullable();
            $table->string('reference')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('reverses_id')->nullable()->constrained('movements');
            $table->timestamp('created_at')->index();
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('name')->nullable();
            $table->string('role');
            $table->boolean('all_sites')->default(false);
            $table->json('site_ids')->nullable();
            $table->string('token', 64)->unique();
            $table->foreignId('invited_by')->constrained('users');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('movements');
        Schema::dropIfExists('stock_levels');
        Schema::dropIfExists('item_photos');
        Schema::dropIfExists('custom_field_values');
        Schema::dropIfExists('items');
        Schema::dropIfExists('item_type_fields');
        Schema::dropIfExists('custom_fields');
        Schema::dropIfExists('item_types');
        Schema::dropIfExists('manufacturers');
    }
};
