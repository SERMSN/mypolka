<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceReturn extends Model
{
    use HasFactory;

    protected $fillable = [
        'seller_id',
        'marketplace',
        'order_id',
        'external_return_id',
        'posting_number',
        'order_number',
        'external_order_id',
        'scheme',
        'type',
        'reason',
        'status',
        'status_label',
        'return_date',
        'technical_return_at',
        'final_at',
        'product_name',
        'sku',
        'offer_id',
        'quantity',
        'amount',
        'currency',
        'price_without_commission',
        'commission_percent',
        'commission_amount',
        'compensation_status_id',
        'compensation_status',
        'compensation_changed_at',
        'storage_amount',
        'storage_days',
        'storage_tariffication_start',
        'utilization_amount',
        'place_id',
        'place_name',
        'target_place_id',
        'target_place_name',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'return_date' => 'datetime',
            'technical_return_at' => 'datetime',
            'final_at' => 'datetime',
            'compensation_changed_at' => 'datetime',
            'storage_tariffication_start' => 'datetime',
            'quantity' => 'integer',
            'amount' => 'decimal:2',
            'price_without_commission' => 'decimal:2',
            'commission_percent' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'storage_amount' => 'decimal:2',
            'storage_days' => 'integer',
            'utilization_amount' => 'decimal:2',
            'raw_payload' => 'array',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
