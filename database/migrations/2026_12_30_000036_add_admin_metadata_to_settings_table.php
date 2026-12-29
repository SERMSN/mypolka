<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('settings', 'label')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->string('label')->nullable()->after('key');
                $table->string('description')->nullable()->after('label');
                $table->boolean('is_public')->default(false)->after('type');
            });
        }

        foreach (DB::table('settings')->get(['id', 'key']) as $setting) {
            DB::table('settings')
                ->where('id', $setting->id)
                ->update(['label' => $setting->key]);
        }
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['label', 'description', 'is_public']);
        });
    }
};
