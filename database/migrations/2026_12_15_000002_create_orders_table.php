<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('order_number')->unique();
            $table->string('customer_name')->nullable();
            $table->string('marketplace', 32);
            $table->string('status', 32);
            $table->decimal('total', 12, 2);
            $table->unsignedInteger('items_count')->default(0);
            $table->timestamp('ordered_at');
            $table->timestamps();

            $table->index(['seller_id', 'ordered_at']);
            $table->index(['seller_id', 'status']);
            $table->index(['seller_id', 'marketplace']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
