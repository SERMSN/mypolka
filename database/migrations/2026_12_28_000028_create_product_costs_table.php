<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained('sellers')->cascadeOnDelete();
            $table->string('sku', 64);
            $table->decimal('cost', 14, 2);
            $table->timestamps();

            $table->unique(['seller_id', 'sku'], 'product_costs_store_sku_unique');
        });

        if (! Schema::hasTable('products')) {
            return;
        }

        $now = now();

        DB::table('products')
            ->whereNotNull('cost')
            ->whereNotNull('sku')
            ->where('sku', '<>', '')
            ->select(['seller_id', 'sku', 'cost'])
            ->orderBy('id')
            ->get()
            ->each(function (object $product) use ($now): void {
                DB::table('product_costs')->updateOrInsert(
                    ['seller_id' => $product->seller_id, 'sku' => $product->sku],
                    ['cost' => $product->cost, 'updated_at' => $now, 'created_at' => $now],
                );
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_costs');
    }
};
