<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductStockSnapshot extends Model
{
    protected $fillable = [
        'product_id',
        'seller_id',
        'marketplace',
        'external_product_id',
        'sku',
        'offer_id',
        'warehouse_id',
        'warehouse_name',
        'scheme',
        'snapshot_date',
        'present',
        'reserved',
        'available',
        'in_transit',
        'idc',
        'ads',
        'cluster_id',
        'cluster_name',
        'turnover_grade',
        'is_current',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('is_current', true);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date',
            'present' => 'integer',
            'reserved' => 'integer',
            'available' => 'integer',
            'in_transit' => 'integer',
            'idc' => 'decimal:2',
            'ads' => 'decimal:2',
            'is_current' => 'boolean',
        ];
    }
}
