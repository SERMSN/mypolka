<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('price_indexes')->nullable()->after('net_price');
            $table->json('commissions')->nullable()->after('price_indexes');
            $table->decimal('acquiring', 8, 2)->nullable()->after('commissions');
            $table->timestamp('price_synced_at')->nullable()->after('synced_at');
            $table->timestamp('stock_synced_at')->nullable()->after('price_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'price_indexes',
                'commissions',
                'acquiring',
                'price_synced_at',
                'stock_synced_at',
            ]);
        });
    }
};
