<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('external_order_number', 128)->nullable();
            $table->string('external_order_id', 64)->nullable();
            $table->string('scheme', 16)->nullable();
            $table->string('raw_status', 64)->nullable();
            $table->string('substatus', 64)->nullable();
            $table->string('delivery_method')->nullable();
            $table->string('warehouse')->nullable();
            $table->string('warehouse_id', 64)->nullable();
            $table->json('financial_data')->nullable();
            $table->json('analytics_data')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'external_order_number',
                'external_order_id',
                'scheme',
                'raw_status',
                'substatus',
                'delivery_method',
                'warehouse',
                'warehouse_id',
                'financial_data',
                'analytics_data',
                'raw_payload',
                'synced_at',
            ]);
        });
    }
};
