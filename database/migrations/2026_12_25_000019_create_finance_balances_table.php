<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('marketplace', 32);
            $table->date('date_from');
            $table->date('date_to');
            $table->string('currency', 3)->default('RUB');
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->decimal('closing_balance', 14, 2)->default(0);
            $table->decimal('accrued', 14, 2)->default(0);
            $table->decimal('payments_total', 14, 2)->default(0);
            $table->json('raw_payload')->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['seller_id', 'marketplace', 'date_from', 'date_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_balances');
    }
};
