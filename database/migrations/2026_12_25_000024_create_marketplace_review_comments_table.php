<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_review_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('review_id')
                ->constrained('marketplace_reviews')
                ->cascadeOnDelete();
            $table->string('marketplace', 32);
            $table->string('external_comment_id', 64);
            $table->boolean('is_owner')->default(false);
            $table->boolean('is_published')->default(false);
            $table->boolean('is_official')->default(false);
            $table->boolean('is_rejected')->default(false);
            $table->text('text')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['seller_id', 'marketplace', 'external_comment_id'],
                'review_comments_external_unique',
            );
            $table->index(
                ['review_id', 'published_at'],
                'review_comments_review_date_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_review_comments');
    }
};
