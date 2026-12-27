<?php

namespace App\Models;

use App\Support\Sync\SyncErrorCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncError extends Model
{
    protected $fillable = [
        'sync_run_id',
        'seller_id',
        'method',
        'external_id',
        'code',
        'category',
        'message',
        'occurred_at',
    ];

    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(SyncRun::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function categoryLabel(): string
    {
        return SyncErrorCategory::labelFor($this->category);
    }

    public function categoryColor(): string
    {
        return SyncErrorCategory::colorFor($this->category);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
        ];
    }
}
