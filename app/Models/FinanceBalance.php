<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceBalance extends Model
{
    use HasFactory;

    protected $fillable = [
        'seller_id',
        'marketplace',
        'date_from',
        'date_to',
        'currency',
        'opening_balance',
        'closing_balance',
        'accrued',
        'payments_total',
        'raw_payload',
        'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'date_from' => 'date',
            'date_to' => 'date',
            'opening_balance' => 'decimal:2',
            'closing_balance' => 'decimal:2',
            'accrued' => 'decimal:2',
            'payments_total' => 'decimal:2',
            'raw_payload' => 'array',
            'fetched_at' => 'datetime',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }
}
