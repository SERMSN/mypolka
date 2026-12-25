<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceReviewComment extends Model
{
    use HasFactory;

    protected $fillable = [
        'seller_id',
        'review_id',
        'marketplace',
        'external_comment_id',
        'is_owner',
        'is_published',
        'is_official',
        'is_rejected',
        'text',
        'published_at',
        'raw_payload',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'is_owner' => 'boolean',
            'is_published' => 'boolean',
            'is_official' => 'boolean',
            'is_rejected' => 'boolean',
            'published_at' => 'datetime',
            'raw_payload' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(MarketplaceReview::class, 'review_id');
    }
}
