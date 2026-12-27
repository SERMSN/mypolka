<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SyncRun extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'seller_id',
        'marketplace',
        'type',
        'mode',
        'status',
        'cursor',
        'records',
        'error',
        'started_at',
        'finished_at',
    ];

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function errors(): HasMany
    {
        return $this->hasMany(SyncError::class);
    }

    public function latestError(): HasOne
    {
        return $this->hasOne(SyncError::class)->latestOfMany('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_QUEUED, self::STATUS_RUNNING]);
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::STATUS_QUEUED, self::STATUS_RUNNING], true);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_SUCCESS, self::STATUS_PARTIAL, self::STATUS_FAILED], true);
    }

    public function statusLabel(): string
    {
        return __('mypolka.sync.statuses.'.$this->status);
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::STATUS_SUCCESS => 'success',
            self::STATUS_PARTIAL, self::STATUS_RUNNING => 'warning',
            self::STATUS_FAILED => 'error',
            self::STATUS_QUEUED => 'info',
            default => 'gray',
        };
    }

    public function typeLabel(): string
    {
        return __('mypolka.sync.types.'.$this->type);
    }

    public function modeLabel(): string
    {
        return __('mypolka.sync.modes.'.$this->mode);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'records' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
