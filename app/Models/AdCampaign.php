<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdCampaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'seller_id',
        'marketplace',
        'external_campaign_id',
        'name',
        'type',
        'raw_type',
        'payment_type',
        'status',
        'raw_status',
        'currency',
        'budget',
        'daily_budget',
        'weekly_budget',
        'starts_at',
        'ends_at',
        'placement',
        'product_autopilot_strategy',
        'raw_payload',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'budget' => 'decimal:2',
            'daily_budget' => 'decimal:2',
            'weekly_budget' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'raw_payload' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function stats(): HasMany
    {
        return $this->hasMany(AdCampaignStat::class, 'campaign_id');
    }
}
