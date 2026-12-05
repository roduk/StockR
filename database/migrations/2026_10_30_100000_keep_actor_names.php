<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Every row that says who did something keeps that person's name beside the
// user id, so history still names them after their user is deleted. Deleting
// a user now clears the id and leaves the name.
return new class extends Migration
{
    /** table => [user id column, name column, user id was required] */
    private const ACTORS = [
        'movements' => ['user_id', 'user_name', true],
        'network_movements' => ['user_id', 'user_name', true],
        'invitations' => ['invited_by', 'invited_by_name', true],
        'items' => ['created_by', 'created_by_name', false],
        'network_parts' => ['created_by', 'created_by_name', false],
        'optic_units' => ['created_by', 'created_by_name', false],
    ];

    public function up(): void
    {
        foreach (self::ACTORS as $table => [$id, $name, $required]) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string($name)->nullable()->after($id));

            DB::table($table)->whereNotNull($id)->update([
                $name => DB::raw("(select users.name from users where users.id = {$table}.{$id})"),
            ]);

            if ($required) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropForeign([$id]));
                Schema::table($table, function (Blueprint $blueprint) use ($id) {
                    $blueprint->foreignId($id)->nullable()->change();
                    $blueprint->foreign($id)->references('id')->on('users')->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::ACTORS as $table => [$id, $name, $required]) {
            if ($required) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropForeign([$id]));
                Schema::table($table, function (Blueprint $blueprint) use ($id) {
                    $blueprint->foreignId($id)->nullable(false)->change();
                    $blueprint->foreign($id)->references('id')->on('users');
                });
            }

            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($name));
        }
    }
};
