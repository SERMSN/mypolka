<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductPriceSnapshot extends Model
{
    protected $fillable = [
        'product_id',
        'seller_id',
        'marketplace',
        'external_product_id',
        'sku',
        'offer_id',
        'snapshot_date',
        'price',
        'old_price',
        'min_price',
        'net_price',
        'currency',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date',
            'price' => 'decimal:2',
            'old_price' => 'decimal:2',
            'min_price' => 'decimal:2',
            'net_price' => 'decimal:2',
        ];
    }
}
