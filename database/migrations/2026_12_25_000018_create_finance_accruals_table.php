<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_accruals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('marketplace', 32);
            $table->string('external_key', 191);
            $table->string('accrual_id', 64)->nullable();
            $table->date('accrual_date');
            $table->unsignedInteger('type_id')->nullable();
            $table->string('type_name')->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('RUB');
            $table->string('category', 32)->nullable();
            $table->string('unit_number', 128)->nullable();
            $table->string('posting_number', 128)->nullable();
            $table->string('sku', 64)->nullable();
            $table->string('product_name')->nullable();
            $table->unsignedInteger('quantity')->nullable();
            $table->decimal('seller_price', 14, 2)->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();

            $table->unique(['seller_id', 'marketplace', 'external_key']);
            $table->index(['seller_id', 'marketplace', 'accrual_date']);
            $table->index(['seller_id', 'posting_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_accruals');
    }
};
