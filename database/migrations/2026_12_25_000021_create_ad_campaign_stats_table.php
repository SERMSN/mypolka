<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_campaign_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained('ad_campaigns')->cascadeOnDelete();
            $table->string('marketplace', 32);
            $table->date('date');
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->decimal('spend', 14, 2)->default(0);
            $table->unsignedInteger('orders')->default(0);
            $table->decimal('revenue', 14, 2)->default(0);
            $table->decimal('ctr', 8, 2)->default(0);
            $table->decimal('cpc', 14, 2)->default(0);
            $table->decimal('drr', 8, 2)->default(0);
            $table->timestamps();

            $table->unique(
                ['campaign_id', 'date'],
                'ad_campaign_stats_campaign_date_unique',
            );
            $table->index(
                ['seller_id', 'marketplace', 'date'],
                'ad_campaign_stats_seller_date_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_campaign_stats');
    }
};
