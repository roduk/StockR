<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A part can now sit in several places at one site, custom fields can be
 * asked when stock moves, and optics are recorded one by one by serial.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Where a site's stock of one part sits. stock_levels keeps the site
        // total; its shelf and container now name the place holding the most.
        Schema::create('stock_places', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_level_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shelf_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('container_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('on_hand')->default(0);
            $table->timestamp('last_counted_at')->nullable();
            $table->timestamps();
            $table->index(['shelf_id', 'container_id']);
        });

        Schema::table('movements', function (Blueprint $table) {
            $table->foreignId('stock_place_id')->nullable()->after('stock_level_id')->constrained()->nullOnDelete();
        });

        // A field describes the part (item types), each optic, or a movement.
        // Movement fields list where they are asked: "items.in", "optics.out".
        Schema::table('custom_fields', function (Blueprint $table) {
            $table->string('describes')->default('part')->after('type');
            $table->json('asked_on')->nullable()->after('describes');
            $table->boolean('required')->default(false)->after('asked_on');
        });

        // Values for fields that are not on an item: each optic, each movement.
        Schema::create('field_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custom_field_id')->constrained()->cascadeOnDelete();
            $table->morphs('subject');
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['custom_field_id', 'subject_type', 'subject_id']);
        });

        // One optic, by serial. Removed optics keep their row so history still
        // names them; adding the same serial again brings the row back.
        Schema::create('optic_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_part_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shelf_id')->nullable()->constrained()->nullOnDelete();
            $table->string('serial')->unique();
            $table->timestamp('removed_at')->nullable()->index();
            $table->timestamp('last_seen_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('network_movements', function (Blueprint $table) {
            $table->string('batch')->nullable()->after('id')->index();
            $table->foreignId('optic_unit_id')->nullable()->after('network_stock_id')->constrained()->nullOnDelete();
            $table->string('serial')->nullable()->after('shelf_label');
            $table->string('reference')->nullable()->after('serial');
            $table->text('note')->nullable()->after('reference');
        });

        $now = now();

        DB::table('stock_levels')->orderBy('id')->each(function ($level) use ($now) {
            $place = DB::table('stock_places')->insertGetId([
                'stock_level_id' => $level->id,
                'shelf_id' => $level->shelf_id,
                'container_id' => $level->container_id,
                'on_hand' => $level->on_hand,
                'last_counted_at' => $level->last_counted_at,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('movements')->where('stock_level_id', $level->id)->update(['stock_place_id' => $place]);
        });

        // Optics counted before serials existed get one placeholder each, so
        // the totals hold until someone scans the real serial in.
        $number = 0;
        DB::table('network_stocks')
            ->join('network_parts', 'network_parts.id', '=', 'network_stocks.network_part_id')
            ->where('network_parts.category', 'optic')
            ->where('network_stocks.on_hand', '>', 0)
            ->select('network_stocks.*')
            ->orderBy('network_stocks.id')
            ->each(function ($stock) use (&$number, $now) {
                for ($i = 0; $i < $stock->on_hand; $i++) {
                    DB::table('optic_units')->insert([
                        'network_part_id' => $stock->network_part_id,
                        'site_id' => $stock->site_id,
                        'shelf_id' => $stock->shelf_id,
                        'serial' => 'NOSERIAL-'.str_pad((string) ++$number, 5, '0', STR_PAD_LEFT),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('network_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('optic_unit_id');
            $table->dropColumn(['batch', 'serial', 'reference', 'note']);
        });
        Schema::dropIfExists('optic_units');
        Schema::dropIfExists('field_entries');
        Schema::table('custom_fields', fn (Blueprint $table) => $table->dropColumn(['describes', 'asked_on', 'required']));
        Schema::table('movements', fn (Blueprint $table) => $table->dropConstrainedForeignId('stock_place_id'));
        Schema::dropIfExists('stock_places');
    }
};
