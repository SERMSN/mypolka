<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketplaceReview extends Model
{
    use HasFactory;

    protected $fillable = [
        'seller_id',
        'marketplace',
        'external_review_id',
        'sku',
        'product_name',
        'rating',
        'text',
        'status',
        'order_status',
        'photos_amount',
        'videos_amount',
        'comments_amount',
        'is_rating_participant',
        'answered',
        'answer_text',
        'answer_published_at',
        'published_at',
        'raw_payload',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'photos_amount' => 'integer',
            'videos_amount' => 'integer',
            'comments_amount' => 'integer',
            'is_rating_participant' => 'boolean',
            'answered' => 'boolean',
            'answer_published_at' => 'datetime',
            'published_at' => 'datetime',
            'raw_payload' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(MarketplaceReviewComment::class, 'review_id');
    }
}
