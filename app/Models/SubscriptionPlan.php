<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'price_monthly',
        'max_stores',
        'max_marketplaces',
        'max_products',
        'features',
        'is_public',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'features' => 'array',
            'price_monthly' => 'decimal:2',
            'max_stores' => 'integer',
            'max_marketplaces' => 'integer',
            'max_products' => 'integer',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $name = is_array($this->name) ? $this->name : [];

        return (string) ($name[$locale] ?? $name['en'] ?? $name[array_key_first($name)] ?? $this->code);
    }

    public function localizedDescription(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $description = is_array($this->description) ? $this->description : [];

        return $description[$locale] ?? $description['en'] ?? null;
    }

    public function annualPrice(int $discountPercent): float
    {
        return round((float) $this->price_monthly * 12 * (1 - max(0, $discountPercent) / 100), 2);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }
}
