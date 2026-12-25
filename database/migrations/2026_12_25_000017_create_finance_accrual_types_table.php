<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_accrual_types', function (Blueprint $table) {
            $table->id();
            $table->string('marketplace', 32);
            $table->string('external_type_id', 64);
            $table->string('name');
            $table->string('description')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['marketplace', 'external_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_accrual_types');
    }
};
