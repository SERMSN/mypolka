<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_stock_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('sellers')->cascadeOnDelete();
            $table->string('marketplace', 32);
            $table->string('external_product_id', 64);
            $table->string('sku', 64)->nullable();
            $table->string('offer_id')->nullable();
            $table->string('warehouse_id', 64);
            $table->string('warehouse_name')->nullable();
            $table->string('scheme', 16);
            $table->date('snapshot_date');
            $table->unsignedInteger('present')->default(0);
            $table->unsignedInteger('reserved')->default(0);
            $table->unsignedInteger('available')->default(0);
            $table->unsignedInteger('in_transit')->default(0);
            $table->decimal('idc', 10, 2)->nullable();
            $table->decimal('ads', 10, 2)->nullable();
            $table->string('cluster_id', 64)->nullable();
            $table->string('cluster_name')->nullable();
            $table->string('turnover_grade', 64)->nullable();
            $table->boolean('is_current')->default(true);
            $table->timestamps();

            $table->unique(
                ['product_id', 'warehouse_id', 'scheme', 'snapshot_date'],
                'stock_snapshots_unique',
            );
            $table->index(['seller_id', 'marketplace', 'sku', 'snapshot_date'], 'stock_snapshots_lookup');
            $table->index(['seller_id', 'is_current'], 'stock_snapshots_current');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_stock_snapshots');
    }
};
