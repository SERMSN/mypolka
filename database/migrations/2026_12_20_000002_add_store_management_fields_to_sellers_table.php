<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            Schema::table('sellers', function (Blueprint $table) {
                $table->dropForeign(['user_id']);
            });
        }

        Schema::table('sellers', function (Blueprint $table) {
            $table->dropUnique('sellers_user_id_unique');
            $table->string('marketplace', 32)->nullable()->after('store_name');
        });

        Schema::table('sellers', function (Blueprint $table) use ($driver) {
            $table->index('user_id');

            if ($driver === 'mysql') {
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            }
        });

        // The existing store avatar becomes the account avatar as well, so the
        // profile keeps its current image after store settings move to the store module.
        DB::table('sellers')
            ->whereNotNull('avatar_path')
            ->orderBy('id')
            ->get(['user_id', 'avatar_path'])
            ->each(function (object $seller): void {
                DB::table('users')
                    ->where('id', $seller->user_id)
                    ->whereNull('avatar_path')
                    ->update(['avatar_path' => $seller->avatar_path]);
            });
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            Schema::table('sellers', function (Blueprint $table) {
                $table->dropForeign(['user_id']);
            });
        }

        Schema::table('sellers', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
            $table->dropColumn('marketplace');
            $table->unique('user_id');
        });

        if ($driver === 'mysql') {
            Schema::table('sellers', function (Blueprint $table) {
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }
};
