<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceAccrual extends Model
{
    use HasFactory;

    protected $fillable = [
        'seller_id',
        'marketplace',
        'external_key',
        'accrual_id',
        'accrual_date',
        'type_id',
        'type_name',
        'amount',
        'currency',
        'category',
        'unit_number',
        'posting_number',
        'sku',
        'product_name',
        'quantity',
        'seller_price',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'accrual_date' => 'date',
            'type_id' => 'integer',
            'amount' => 'decimal:2',
            'quantity' => 'integer',
            'seller_price' => 'decimal:2',
            'raw_payload' => 'array',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }
}
