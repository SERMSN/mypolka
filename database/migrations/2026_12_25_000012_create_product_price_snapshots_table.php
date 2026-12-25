<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_price_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('sellers')->cascadeOnDelete();
            $table->string('marketplace', 32);
            $table->string('external_product_id', 64);
            $table->string('sku', 64)->nullable();
            $table->string('offer_id')->nullable();
            $table->date('snapshot_date');
            $table->decimal('price', 14, 2);
            $table->decimal('old_price', 14, 2)->nullable();
            $table->decimal('min_price', 14, 2)->nullable();
            $table->decimal('net_price', 14, 2)->nullable();
            $table->string('currency', 8)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'snapshot_date'], 'price_snapshots_product_date_unique');
            $table->index(['seller_id', 'marketplace', 'sku', 'snapshot_date'], 'price_snapshots_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_price_snapshots');
    }
};
