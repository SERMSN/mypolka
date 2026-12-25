<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('offer_id', 128)->nullable();
            $table->decimal('customer_price', 14, 2)->nullable();
            $table->decimal('commission', 14, 2)->nullable();
            $table->decimal('payout', 14, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['offer_id', 'customer_price', 'commission', 'payout']);
        });
    }
};
