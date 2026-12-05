<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('city')->nullable();
            // A mobile site (a van) holds stock loose, with no rooms or shelves.
            $table->boolean('is_mobile')->default(false);
            $table->boolean('digest_enabled')->default(true);
            $table->string('digest_time', 5)->default('07:00');
            $table->boolean('zero_alert_enabled')->default(true);
            $table->unsignedSmallInteger('count_interval_days')->default(30);
            $table->timestamps();
        });

        Schema::create('site_user', function (Blueprint $table) {
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['site_id', 'user_id']);
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('purpose')->nullable();
            $table->timestamps();
        });

        Schema::create('shelves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('holds')->nullable();
            $table->timestamp('last_counted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('containers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shelf_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('holds')->nullable();
            $table->timestamp('last_counted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('containers');
        Schema::dropIfExists('shelves');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('site_user');
        Schema::dropIfExists('sites');
    }
};
