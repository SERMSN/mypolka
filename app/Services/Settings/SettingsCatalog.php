<?php

namespace App\Services\Settings;

use App\Models\Setting;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin-facing metadata, grouping and validation for database settings.
 */
class SettingsCatalog
{
    /** @var array<string, string> */
    private const DESCRIPTION_KEYS = [
        'stores.default_limit' => 'mypolka.admin.settings.descriptions.storesDefaultLimit',
        'subscription.trial_days' => 'mypolka.admin.settings.descriptions.subscriptionTrialDays',
        'subscription.expired_visible_products' => 'mypolka.admin.settings.descriptions.subscriptionExpiredVisibleProducts',
        'subscription.annual_discount_percent' => 'mypolka.admin.settings.descriptions.subscriptionAnnualDiscount',
        'subscription.existing_account_plan' => 'mypolka.admin.settings.descriptions.subscriptionExistingAccountPlan',
        'subscription.existing_account_months' => 'mypolka.admin.settings.descriptions.subscriptionExistingAccountMonths',
        'cabinet.cache.enabled' => 'mypolka.admin.settings.descriptions.cacheEnabled',
        'cabinet.cache.overview_ttl' => 'mypolka.admin.settings.descriptions.cacheOverviewTtl',
        'cabinet.cache.counters_ttl' => 'mypolka.admin.settings.descriptions.cacheCountersTtl',
        'cabinet.cache.analytics_ttl' => 'mypolka.admin.settings.descriptions.cacheAnalyticsTtl',
        'ozon.sync.reconciliation_frequency_minutes' => 'mypolka.admin.settings.descriptions.ozonReconciliationFrequency',
        'ozon.sync.rate_limit.enabled' => 'mypolka.admin.settings.descriptions.ozonRateLimitEnabled',
        'maintenance.enabled' => 'mypolka.admin.settings.descriptions.siteModeEnabled',
        'maintenance.mode' => 'mypolka.admin.settings.descriptions.siteModeMode',
    ];

    /**
     * @return list<array{code: string, label: string, description: string, count: int}>
     */
    public function groups(): array
    {
        return array_map(fn (string $group): array => [
            'code' => $group,
            'label' => $this->groupLabel($group),
            'description' => $this->groupDescription($group),
            'count' => 0,
        ], SettingsService::GROUPS);
    }

    public function groupLabel(string $group): string
    {
        return __('mypolka.admin.settings.groups.'.$group.'.label');
    }

    public function groupDescription(string $group): string
    {
        return __('mypolka.admin.settings.groups.'.$group.'.description');
    }

    public function settingLabel(Setting $setting): string
    {
        if (filled($setting->label) && $setting->label !== $setting->key) {
            return __($setting->label);
        }

        $segments = $this->relativeSegments($setting->group_name, $setting->key);

        if ($segments === []) {
            return $setting->key;
        }

        if (count($segments) > 1 && is_numeric(end($segments))) {
            $index = array_pop($segments);
            $parent = array_pop($segments);

            return $this->segmentLabel((string) $parent).' · '.$index;
        }

        return $this->segmentLabel((string) end($segments));
    }

    public function settingDescription(Setting $setting): ?string
    {
        if (filled($setting->description) && $setting->description !== $setting->key) {
            return __($setting->description);
        }

        $key = self::DESCRIPTION_KEYS[$setting->key] ?? null;

        return $key !== null ? __($key) : null;
    }

    public function subgroup(string $group, string $key): string
    {
        $segments = $this->relativeSegments($group, $key);

        return match ($group) {
            'marketplaces' => $segments[0] ?? 'general',
            'ozon' => $this->ozonSubgroup($segments),
            'cabinet' => $this->cabinetSubgroup($segments),
            default => 'general',
        };
    }

    public function subgroupLabel(string $subgroup): string
    {
        if ($subgroup === 'general') {
            return __('mypolka.admin.settings.subgroups.general');
        }

        return collect(explode('.', $subgroup))
            ->map(fn (string $segment): string => $this->segmentLabel($segment))
            ->implode(' · ');
    }

    /**
     * @return array<int, string>
     */
    public function rules(Setting $setting): array
    {
        if ($setting->key === 'maintenance.mode') {
            return ['required', Rule::in(['coming_soon', 'maintenance'])];
        }

        return match ($setting->type) {
            'bool' => ['required', 'boolean'],
            'int' => ['required', 'integer', 'min:'.$this->intMin($setting->key), 'max:'.$this->intMax($setting->key)],
            'float' => ['required', 'numeric', 'min:0', 'max:'.$this->floatMax($setting->key)],
            'json' => ['nullable', 'json'],
            'null' => $this->nullRules($setting->key),
            default => $this->stringRules($setting->key),
        };
    }

    public function inputType(Setting $setting): string
    {
        if ($setting->key === 'maintenance.mode') {
            return 'select';
        }

        return match ($setting->type) {
            'bool' => 'checkbox',
            'int', 'float' => 'number',
            'json' => 'json',
            'null' => $setting->key === 'stores.default_limit' ? 'number' : 'text',
            default => 'text',
        };
    }

    /**
     * @return array<string, string>
     */
    public function options(Setting $setting): array
    {
        if ($setting->key === 'maintenance.mode') {
            return [
                'coming_soon' => __('mypolka.admin.settings.modes.comingSoon'),
                'maintenance' => __('mypolka.admin.settings.modes.maintenance'),
            ];
        }

        return [];
    }

    public function castValue(Setting $setting, mixed $value): mixed
    {
        if ($setting->type === 'bool') {
            return (bool) $value;
        }

        if ($setting->type === 'int') {
            return (int) $value;
        }

        if ($setting->type === 'float') {
            return (float) $value;
        }

        if ($setting->type === 'json') {
            return blank($value) ? null : json_decode((string) $value, true, 512, JSON_THROW_ON_ERROR);
        }

        if ($setting->type === 'null') {
            if (blank($value)) {
                return null;
            }

            return $setting->key === 'stores.default_limit'
                ? (int) $value
                : (string) $value;
        }

        return (string) $value;
    }

    /**
     * @return list<string>
     */
    private function relativeSegments(string $group, string $key): array
    {
        if (! str_starts_with($key, $group.'.')) {
            return [];
        }

        return explode('.', Str::after($key, $group.'.'));
    }

    /**
     * @param  list<string>  $segments
     */
    private function ozonSubgroup(array $segments): string
    {
        if (($segments[0] ?? null) !== 'sync') {
            return 'general';
        }

        if (($segments[1] ?? null) === 'types' && isset($segments[2])) {
            return 'sync.types.'.$segments[2];
        }

        if (($segments[1] ?? null) === 'rate_limit') {
            if (($segments[2] ?? null) === 'methods' && isset($segments[3])) {
                return 'sync.rate_limit.methods.'.$segments[3];
            }

            if (($segments[2] ?? null) === 'global') {
                return 'sync.rate_limit.global';
            }

            return 'sync.rate_limit';
        }

        if (($segments[1] ?? null) === 'retry') {
            return 'sync.retry';
        }

        return 'sync';
    }

    /**
     * @param  list<string>  $segments
     */
    private function cabinetSubgroup(array $segments): string
    {
        $first = $segments[0] ?? 'general';

        if ($first === 'demo' && isset($segments[1])) {
            return 'demo.'.$segments[1];
        }

        return $first;
    }

    private function segmentLabel(string $segment): string
    {
        if (is_numeric($segment)) {
            return $segment;
        }

        $key = 'mypolka.admin.settings.segments.'.str_replace('-', '_', $segment);

        return Lang::has($key) ? __($key) : $segment;
    }

    private function intMin(string $key): int
    {
        if (in_array($key, ['ozon.timeout', 'ozon.connect_timeout', 'ozon.sync.timeout'], true)) {
            return 1;
        }

        return str_ends_with($key, 'frequency_minutes')
            || str_ends_with($key, 'max_attempts')
            || str_ends_with($key, 'max_polls')
            || str_ends_with($key, 'max_report_days')
            || str_ends_with($key, 'poll_interval_seconds')
            || str_ends_with($key, 'decay_seconds')
            || str_ends_with($key, 'incremental_days')
            || str_ends_with($key, 'lookback_days')
            || str_ends_with($key, 'max_wait_seconds')
                ? 1
                : 0;
    }

    private function intMax(string $key): int
    {
        return str_ends_with($key, '_ttl') ? 604800 : 100000000;
    }

    private function floatMax(string $key): int
    {
        $rateKeys = [
            'cabinet.analytics.ads_rate',
            'cabinet.analytics.storage_rate',
            'cabinet.analytics.tax_rate',
            'cabinet.finance.storage_rate',
            'cabinet.finance.payout_share',
        ];

        if (
            in_array($key, $rateKeys, true)
            || str_contains($key, '.demo.commission_rates.')
            || str_contains($key, '.demo.marketplace_account_weights.')
        ) {
            return 1;
        }

        if (str_contains($key, 'percent') || str_contains($key, 'threshold')) {
            return 100;
        }

        return 100000;
    }

    /**
     * @return array<int, string>
     */
    private function nullRules(string $key): array
    {
        if ($key === 'stores.default_limit') {
            return ['nullable', 'integer', 'min:0', 'max:100000'];
        }

        return ['nullable', 'string', 'max:2000'];
    }

    /**
     * @return array<int, mixed>
     */
    private function stringRules(string $key): array
    {
        if (str_ends_with($key, '.color')) {
            return ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        }

        if (in_array($key, ['ozon.seller_base_url', 'ozon.performance_base_url'], true)) {
            return ['required', 'url', 'max:2048'];
        }

        if ($key === 'subscription.existing_account_plan') {
            return ['required', 'string', Rule::exists('subscription_plans', 'code')];
        }

        return ['required', 'string', 'max:2000'];
    }
}
