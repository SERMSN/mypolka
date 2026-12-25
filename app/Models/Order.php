<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    /**
     * Statuses that count towards revenue and sold units.
     */
    public const BILLABLE_STATUSES = ['processing', 'shipped', 'delivered'];

    public const PER_PAGE_OPTIONS = [10, 30, 50, 100, 500];

    public const DEFAULT_PER_PAGE = 10;

    public const STATUSES = [
        'processing' => 'mypolka.statuses.processing',
        'shipped' => 'mypolka.statuses.shipped',
        'delivered' => 'mypolka.statuses.delivered',
        'cancelled' => 'mypolka.statuses.cancelled',
        'returned' => 'mypolka.statuses.returned',
    ];

    protected $fillable = [
        'seller_id',
        'order_number',
        'external_order_number',
        'external_order_id',
        'customer_name',
        'marketplace',
        'status',
        'scheme',
        'raw_status',
        'substatus',
        'delivery_method',
        'warehouse',
        'warehouse_id',
        'total',
        'items_count',
        'ordered_at',
        'financial_data',
        'analytics_data',
        'raw_payload',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'ordered_at' => 'datetime',
            'financial_data' => 'array',
            'analytics_data' => 'array',
            'raw_payload' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(MarketplaceReturn::class);
    }

    public function scopeBillable(Builder $query): Builder
    {
        return $query->whereIn('status', self::BILLABLE_STATUSES);
    }

    public function statusLabel(): string
    {
        return __(
            self::STATUSES[$this->status] ?? 'mypolka.statuses.'.$this->status
        );
    }

    public function marketplaceLabel(): string
    {
        $marketplace = config('marketplaces.'.$this->marketplace);

        return $marketplace
            ? __($marketplace['label'])
            : ucfirst($this->marketplace);
    }

    public function statusBadgeColor(): string
    {
        return match ($this->status) {
            'delivered' => 'success',
            'processing' => 'warning',
            'shipped' => 'info',
            'cancelled', 'returned' => 'error',
            default => 'gray',
        };
    }
}
