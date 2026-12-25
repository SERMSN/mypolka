<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->timestamp('reviews_synced_at')->nullable()->after('performance_checked_at');
            $table->boolean('reviews_unavailable')->default(false)->after('reviews_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->dropColumn(['reviews_synced_at', 'reviews_unavailable']);
        });
    }
};
