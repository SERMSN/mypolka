<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_costs', 'effective_from')) {
            Schema::table('product_costs', function (Blueprint $table) {
                $table->date('effective_from')->nullable()->after('cost');
            });
        }

        DB::table('product_costs')
            ->whereNull('effective_from')
            ->update(['effective_from' => '2020-01-01']);

        Schema::table('product_costs', function (Blueprint $table) {
            if (! Schema::hasIndex('product_costs', 'product_costs_seller_id_index')) {
                $table->index('seller_id', 'product_costs_seller_id_index');
            }
        });

        Schema::table('product_costs', function (Blueprint $table) {
            if (Schema::hasIndex('product_costs', 'product_costs_store_sku_unique')) {
                $table->dropUnique('product_costs_store_sku_unique');
            }

            if (! Schema::hasIndex('product_costs', 'product_costs_store_sku_effective_unique')) {
                $table->unique(['seller_id', 'sku', 'effective_from'], 'product_costs_store_sku_effective_unique');
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_costs', function (Blueprint $table) {
            $table->dropUnique('product_costs_store_sku_effective_unique');
            $table->unique(['seller_id', 'sku'], 'product_costs_store_sku_unique');
            $table->dropColumn('effective_from');
        });
    }
};
