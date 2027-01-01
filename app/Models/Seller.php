<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Seller extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'store_name',
        'marketplace',
        'data_source',
        'connection_status',
        'connection_error',
        'connection_checked_at',
        'ozon_company_name',
        'currency_code',
        'subscription_type',
        'api_key_expires_at',
        'api_methods',
        'roles_checked_at',
        'last_synced_at',
        'api_key',
        'client_id',
        'performance_client_id',
        'performance_client_secret',
        'performance_connection_status',
        'performance_connection_error',
        'performance_checked_at',
        'reviews_synced_at',
        'reviews_unavailable',
        'reviews_unavailable_reason',
    ];

    protected $hidden = [
        'api_key',
        'performance_client_secret',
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

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function syncRuns(): HasMany
    {
        return $this->hasMany(SyncRun::class);
    }

    public function syncErrors(): HasMany
    {
        return $this->hasMany(SyncError::class);
    }

    public function latestSyncRun(): HasOne
    {
        return $this->hasOne(SyncRun::class)->latestOfMany('id');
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

    /**
     * @return list<int>
     */
    public function aggregateStoreIds(): array
    {
        return $this->aggregateStoreIds ?? [];
    }

    /**
     * Store IDs whose data belongs to this seller scope.
     *
     * @return list<int>
     */
    public function dataStoreIds(): array
    {
        return $this->isAggregate() ? $this->aggregateStoreIds() : [$this->getKey()];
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
            'performance_client_secret' => 'encrypted',
            'connection_checked_at' => 'datetime',
            'api_key_expires_at' => 'datetime',
            'api_methods' => 'array',
            'roles_checked_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'performance_checked_at' => 'datetime',
            'reviews_synced_at' => 'datetime',
            'reviews_unavailable' => 'boolean',
        ];
    }

    public function usesDemoData(): bool
    {
        return $this->data_source === 'demo';
    }

    public function usesRealData(): bool
    {
        return in_array($this->data_source, ['ozon', 'wb'], true);
    }

    public function isWildberries(): bool
    {
        return $this->marketplace === 'wildberries';
    }

    public function hasApiKey(): bool
    {
        return filled($this->getRawOriginal('api_key'));
    }

    public function hasPerformanceClientSecret(): bool
    {
        return filled($this->getRawOriginal('performance_client_secret'));
    }

    public function hasPerformanceCredentials(): bool
    {
        return filled($this->performance_client_id) && $this->hasPerformanceClientSecret();
    }

    public function apiMethodAvailable(string $method): ?bool
    {
        $methods = $this->api_methods;

        if (! is_array($methods) || $methods === []) {
            return null;
        }

        return in_array($method, $methods, true);
    }

    public function reviewReadAvailable(): ?bool
    {
        if ($this->isWildberries()) {
            return in_array('questions', (array) $this->api_methods, true);
        }

        $list = $this->apiMethodAvailable('/v2/review/list');
        $comments = $this->apiMethodAvailable('/v1/review/comment/list');

        if ($list === null || $comments === null) {
            return null;
        }

        return $list && $comments;
    }

    public function reviewReplyAvailable(): ?bool
    {
        if ($this->isWildberries()) {
            return in_array('questions', (array) $this->api_methods, true);
        }

        return $this->apiMethodAvailable('/v1/review/comment/create');
    }

    public function connectionStatusLabel(): string
    {
        $status = $this->connection_status ?: 'unchecked';

        return __('mypolka.stores.connection.statuses.'.$status);
    }

    public function connectionStatusColor(): string
    {
        return match ($this->connection_status) {
            'connected' => 'success',
            'error' => 'error',
            default => 'gray',
        };
    }

    public function performanceConnectionStatusLabel(): string
    {
        if (! $this->hasPerformanceCredentials()) {
            return __('mypolka.stores.performance.notConfigured');
        }

        $status = $this->performance_connection_status ?: 'unchecked';

        return __('mypolka.stores.performance.statuses.'.$status);
    }

    public function performanceConnectionStatusColor(): string
    {
        if (! $this->hasPerformanceCredentials()) {
            return 'gray';
        }

        return match ($this->performance_connection_status) {
            'connected' => 'success',
            'error' => 'error',
            default => 'gray',
        };
    }
}
