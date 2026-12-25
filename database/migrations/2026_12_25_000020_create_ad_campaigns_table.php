<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('marketplace', 32);
            $table->string('external_campaign_id', 64);
            $table->string('name');
            $table->string('type', 32);
            $table->string('raw_type', 64)->nullable();
            $table->string('payment_type', 32)->nullable();
            $table->string('status', 32);
            $table->string('raw_status', 64)->nullable();
            $table->string('currency', 3)->default('RUB');
            $table->decimal('budget', 14, 2)->nullable();
            $table->decimal('daily_budget', 14, 2)->nullable();
            $table->decimal('weekly_budget', 14, 2)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('placement', 255)->nullable();
            $table->string('product_autopilot_strategy', 128)->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['seller_id', 'marketplace', 'external_campaign_id'],
                'ad_campaigns_external_unique',
            );
            $table->index(
                ['seller_id', 'marketplace', 'status'],
                'ad_campaigns_status_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_campaigns');
    }
};
