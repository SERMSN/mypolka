<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Seller extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'store_name',
        'marketplace',
        'api_key',
        'client_id',
    ];

    protected $hidden = [
        'api_key',
    ];

    /** @var list<int>|null */
    private ?array $aggregateStoreIds = null;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Query orders for this store, or across every store for an aggregate scope.
     */
    public function orderQuery(): Builder
    {
        if ($this->isAggregate()) {
            return Order::query()->whereIn('seller_id', $this->aggregateStoreIds);
        }

        return Order::query()->where('seller_id', $this->getKey());
    }

    public function setAggregateStoreIds(array $storeIds): static
    {
        $this->aggregateStoreIds = array_values(array_map('intval', $storeIds));

        return $this;
    }

    public function isAggregate(): bool
    {
        return $this->aggregateStoreIds !== null;
    }

    public function marketplaceLabel(): string
    {
        if (! $this->marketplace || ! config('marketplaces.'.$this->marketplace)) {
            return __('mypolka.stores.marketplaceNotSet');
        }

        return __(config('marketplaces.'.$this->marketplace.'.label'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
        ];
    }
}
