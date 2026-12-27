<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_errors', function (Blueprint $table) {
            $table->string('category', 32)->nullable()->after('code');
            $table->index(['seller_id', 'category'], 'sync_errors_seller_category');
        });
    }

    public function down(): void
    {
        Schema::table('sync_errors', function (Blueprint $table) {
            $table->dropIndex('sync_errors_seller_category');
            $table->dropColumn('category');
        });
    }
};
