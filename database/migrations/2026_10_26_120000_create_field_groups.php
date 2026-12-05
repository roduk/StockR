<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Field groups, as in HaloPSA: a named, reusable set of fields with its own
 * field list. A type's field list holds loose fields and whole groups.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('header')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('field_group_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_group_id')->constrained()->cascadeOnDelete();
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
            $table->unique(['field_group_id', 'custom_field_id']);
        });

        Schema::table('item_type_fields', function (Blueprint $table) {
            $table->foreignId('custom_field_id')->nullable()->change();
            $table->foreignId('field_group_id')->nullable()->after('custom_field_id')->constrained()->cascadeOnDelete();
            $table->unique(['item_type_id', 'field_group_id']);
        });
    }

    public function down(): void
    {
        Schema::table('item_type_fields', function (Blueprint $table) {
            $table->dropUnique(['item_type_id', 'field_group_id']);
            $table->dropConstrainedForeignId('field_group_id');
        });

        Schema::dropIfExists('field_group_fields');
        Schema::dropIfExists('field_groups');
    }
};
