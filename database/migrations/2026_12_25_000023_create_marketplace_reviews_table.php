<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('marketplace', 32);
            $table->string('external_review_id', 64);
            $table->string('sku', 64)->nullable();
            $table->string('product_name')->nullable();
            $table->unsignedTinyInteger('rating')->default(0);
            $table->text('text')->nullable();
            $table->string('status', 32)->nullable();
            $table->string('order_status', 32)->nullable();
            $table->unsignedSmallInteger('photos_amount')->default(0);
            $table->unsignedSmallInteger('videos_amount')->default(0);
            $table->unsignedInteger('comments_amount')->default(0);
            $table->boolean('is_rating_participant')->default(false);
            $table->boolean('answered')->default(false);
            $table->text('answer_text')->nullable();
            $table->timestamp('answer_published_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['seller_id', 'marketplace', 'external_review_id'],
                'marketplace_reviews_external_unique',
            );
            $table->index(
                ['seller_id', 'marketplace', 'published_at'],
                'marketplace_reviews_date_index',
            );
            $table->index(
                ['seller_id', 'marketplace', 'answered'],
                'marketplace_reviews_answered_index',
            );
            $table->index(['seller_id', 'sku'], 'marketplace_reviews_sku_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_reviews');
    }
};
