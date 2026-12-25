<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('marketplace', 32);
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('external_return_id', 64);
            $table->string('posting_number', 128)->nullable();
            $table->string('order_number', 128)->nullable();
            $table->string('external_order_id', 64)->nullable();
            $table->string('scheme', 16)->nullable();
            $table->string('type', 64)->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('status', 64)->nullable();
            $table->string('status_label')->nullable();
            $table->timestamp('return_date')->nullable();
            $table->timestamp('technical_return_at')->nullable();
            $table->timestamp('final_at')->nullable();
            $table->string('product_name')->nullable();
            $table->string('sku', 64)->nullable();
            $table->string('offer_id', 128)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('currency', 3)->default('RUB');
            $table->decimal('price_without_commission', 14, 2)->nullable();
            $table->decimal('commission_percent', 8, 2)->nullable();
            $table->decimal('commission_amount', 14, 2)->nullable();
            $table->string('compensation_status_id', 32)->nullable();
            $table->string('compensation_status')->nullable();
            $table->timestamp('compensation_changed_at')->nullable();
            $table->decimal('storage_amount', 14, 2)->nullable();
            $table->unsignedInteger('storage_days')->nullable();
            $table->timestamp('storage_tariffication_start')->nullable();
            $table->decimal('utilization_amount', 14, 2)->nullable();
            $table->string('place_id', 64)->nullable();
            $table->string('place_name')->nullable();
            $table->string('target_place_id', 64)->nullable();
            $table->string('target_place_name')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();

            $table->unique(
                ['seller_id', 'marketplace', 'external_return_id'],
                'marketplace_returns_external_unique',
            );
            $table->index(['seller_id', 'posting_number']);
            $table->index(['seller_id', 'order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_returns');
    }
};
