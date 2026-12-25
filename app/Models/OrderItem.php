<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_name',
        'sku',
        'offer_id',
        'quantity',
        'price',
        'customer_price',
        'commission',
        'payout',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'customer_price' => 'decimal:2',
            'commission' => 'decimal:2',
            'payout' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
