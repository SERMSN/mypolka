<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_resolutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained('sellers')->cascadeOnDelete();
            $table->string('alert_id', 191);
            $table->timestamp('resolved_at');
            $table->timestamps();

            $table->unique(['seller_id', 'alert_id'], 'alert_resolutions_unique');
            $table->index('resolved_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_resolutions');
    }
};
