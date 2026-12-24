<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained('sellers')->cascadeOnDelete();
            $table->string('marketplace', 32);
            $table->string('external_product_id', 64);
            $table->string('offer_id')->nullable();
            $table->string('sku', 64)->nullable();
            $table->string('name');
            $table->string('category_id', 64)->nullable();
            $table->string('category_name')->nullable();
            $table->string('type_id', 64)->nullable();
            $table->string('type_name')->nullable();
            $table->string('brand')->nullable();
            $table->decimal('price', 14, 2)->nullable();
            $table->decimal('old_price', 14, 2)->nullable();
            $table->decimal('min_price', 14, 2)->nullable();
            $table->decimal('net_price', 14, 2)->nullable();
            $table->decimal('cost', 14, 2)->nullable();
            $table->string('currency', 8)->nullable();
            $table->unsignedInteger('stock_available')->default(0);
            $table->unsignedInteger('stock_fbo')->default(0);
            $table->unsignedInteger('stock_fbs')->default(0);
            $table->unsignedInteger('in_transit')->default(0);
            $table->unsignedInteger('photo_count')->default(0);
            $table->unsignedInteger('video_count')->default(0);
            $table->unsignedInteger('description_length')->default(0);
            $table->unsignedInteger('characteristics_count')->default(0);
            $table->decimal('content_rating', 5, 2)->nullable();
            $table->text('description')->nullable();
            $table->json('images')->nullable();
            $table->json('barcodes')->nullable();
            $table->json('attributes')->nullable();
            $table->json('raw')->nullable();
            $table->boolean('has_photo')->default(false);
            $table->boolean('has_barcode')->default(false);
            $table->boolean('has_seo_title')->default(false);
            $table->boolean('has_seo_description')->default(false);
            $table->boolean('has_video')->default(false);
            $table->boolean('archived')->default(false);
            $table->boolean('is_present')->default(true);
            $table->string('status', 32)->default('active');
            $table->string('raw_status', 64)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['seller_id', 'marketplace', 'external_product_id'], 'products_store_marketplace_external_unique');
            $table->index(['seller_id', 'marketplace', 'sku']);
            $table->index(['seller_id', 'marketplace', 'offer_id']);
            $table->index(['seller_id', 'marketplace', 'is_present']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
