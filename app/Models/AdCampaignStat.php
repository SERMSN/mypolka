<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdCampaignStat extends Model
{
    use HasFactory;

    protected $fillable = [
        'seller_id',
        'campaign_id',
        'marketplace',
        'date',
        'impressions',
        'clicks',
        'spend',
        'orders',
        'revenue',
        'ctr',
        'cpc',
        'drr',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'impressions' => 'integer',
            'clicks' => 'integer',
            'spend' => 'decimal:2',
            'orders' => 'integer',
            'revenue' => 'decimal:2',
            'ctr' => 'decimal:2',
            'cpc' => 'decimal:2',
            'drr' => 'decimal:2',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdCampaign::class, 'campaign_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }
}
