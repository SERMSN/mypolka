<?php

namespace App\Services\Cabinet;

use App\Models\AlertResolution;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Support\Cabinet\AlertSeverity;
use App\Support\Cabinet\AlertType;
use App\Support\Cabinet\CabinetPeriod;
use App\Support\Format;
use App\Support\Ui\BadgeVariants;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Per-seller alert feed derived from fixture or synced market conditions.
 */
class CabinetAlertService
{
    /** @var array<string, CarbonImmutable> */
    private array $observedAtCache = [];

    public function __construct(
        private readonly CabinetDataService $data,
        private readonly CabinetAnalyticsService $analytics,
        private readonly CabinetAdvertisingService $advertising,
        private readonly CabinetPriceService $prices,
        private readonly CabinetReviewService $reviews,
        private readonly CabinetDemoState $state,
        private readonly CabinetReadCache $cache,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function insights(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        $alerts = $this->alerts($seller, $period, $marketplace);
        $open = array_values(array_filter($alerts, fn (array $alert): bool => ! $alert['resolved']));
        $critical = count(array_filter($open, fn (array $alert): bool => $alert['severity']['key'] === AlertSeverity::Critical->value));
        $warning = count(array_filter($open, fn (array $alert): bool => $alert['severity']['key'] === AlertSeverity::Warning->value));
        $resolved = count(array_filter($alerts, fn (array $alert): bool => $alert['resolved']));

        return [
            'cards' => [
                [
                    'key' => 'critical',
                    'icon' => 'alert-triangle',
                    'label' => __('mypolka.cabinet.alerts.cards.critical'),
                    'value' => Format::number($critical),
                    'hint' => __('mypolka.cabinet.alerts.cards.critical_hint'),
                    'tone' => 'red',
                ],
                [
                    'key' => 'warning',
                    'icon' => 'alert-triangle',
                    'label' => __('mypolka.cabinet.alerts.cards.warning'),
                    'value' => Format::number($warning),
                    'hint' => __('mypolka.cabinet.alerts.cards.warning_hint'),
                    'tone' => 'amber',
                ],
                [
                    'key' => 'open',
                    'icon' => 'bell',
                    'label' => __('mypolka.cabinet.alerts.cards.open'),
                    'value' => Format::number(count($open)),
                    'hint' => __('mypolka.cabinet.alerts.cards.open_hint'),
                    'tone' => null,
                ],
                [
                    'key' => 'resolved',
                    'icon' => 'check-circle',
                    'label' => __('mypolka.cabinet.alerts.cards.resolved'),
                    'value' => Format::number($resolved),
                    'hint' => __('mypolka.cabinet.alerts.cards.resolved_hint'),
                    'tone' => 'green',
                ],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function alerts(
        Seller $seller,
        CabinetPeriod $period,
        ?string $marketplace = null,
        bool $present = true,
    ): array {
        return $this->cache->rememberPeriodRows(
            $present ? 'alerts' : 'alerts_raw',
            $seller,
            $period,
            $marketplace,
            function () use ($seller, $period, $marketplace, $present): array {
                return $this->buildAlerts($seller, $period, $marketplace, $present);
            },
            $this->data->realMarketplaces($seller) === [],
        );
    }

    private function buildAlerts(
        Seller $seller,
        CabinetPeriod $period,
        ?string $marketplace = null,
        bool $present = true,
    ): array {
        [$from, $to] = $period->range();
        $alerts = [];
        $real = $this->data->realMarketplaces($seller) !== [];

        foreach ($this->analytics->stockRows($seller, $period, $marketplace) as $row) {
            $days = $row['days_of_stock_raw'];

            if ($days === null || $days >= (int) config('cabinet.stock.low_days', 7)) {
                continue;
            }

            $id = 'stock_low|'.$row['id'];
            $createdAt = $this->observedAt($seller, 'stocks', $id);
            $available = (int) $row['available_raw'];
            $resolvedAt = $real ? null : $this->seedResolvedAt($seller, $id, $createdAt);

            $alerts[] = $this->make(
                $id,
                AlertType::StockLow,
                $days < (int) config('cabinet.stock.critical_days', 3)
                    ? AlertSeverity::Critical
                    : AlertSeverity::Warning,
                __('mypolka.cabinet.alerts.titles.stock_low', [
                    'product' => $row['name'],
                    'days' => Format::number((int) floor($days)),
                ]),
                __('mypolka.cabinet.alerts.descriptions.stock_low', [
                    'warehouse' => $row['warehouse']['name'],
                    'available' => Format::number($available).' '.__('mypolka.cabinet.units.pcs'),
                ]),
                $createdAt,
                $resolvedAt,
                $row['marketplace']['key'],
                route('stocks.index'),
                'listing',
                $row['id'],
            );
        }

        foreach ($this->advertising->rows($seller, $period, $marketplace) as $row) {
            $drr = (float) $row['drr_raw'];

            if ($drr < (float) config('cabinet.alerts.ad_drr_threshold', 25.0)) {
                continue;
            }

            $id = 'ad_drr|'.$row['id'];
            $createdAt = $this->observedAt($seller, 'advertising', $id);

            $alerts[] = $this->make(
                $id,
                AlertType::AdDrr,
                $drr >= (float) config('cabinet.alerts.ad_drr_critical_threshold', 40.0)
                    ? AlertSeverity::Critical
                    : AlertSeverity::Warning,
                __('mypolka.cabinet.alerts.titles.ad_drr', [
                    'campaign' => $row['name'],
                    'drr' => $row['drr'],
                ]),
                __('mypolka.cabinet.alerts.descriptions.ad_drr', [
                    'spend' => $row['spend'],
                    'revenue' => $row['revenue'],
                ]),
                $createdAt,
                $real ? null : $this->seedResolvedAt($seller, $id, $createdAt),
                $row['marketplace']['key'],
                route('advertising.index'),
                'campaign',
                $row['id'],
            );
        }

        $unanswered = $this->reviews->unansweredCountInPeriod($seller, $period, $marketplace);

        if ($unanswered > 0) {
            $id = 'review_unanswered|'.($marketplace ?? 'all').'|'.$unanswered;
            $createdAt = $this->observedAt($seller, 'reviews', $id);

            $alerts[] = $this->make(
                $id,
                AlertType::ReviewUnanswered,
                $unanswered >= (int) config('cabinet.alerts.unanswered_reviews_critical_count', 10)
                    ? AlertSeverity::Critical
                    : AlertSeverity::Warning,
                __('mypolka.cabinet.alerts.titles.review_unanswered', [
                    'count' => Format::number($unanswered),
                ]),
                __('mypolka.cabinet.alerts.descriptions.review_unanswered'),
                $createdAt,
                null,
                $marketplace,
                route('reviews.index'),
                'seller',
                (string) $seller->id,
            );
        }

        foreach ($this->prices->rows($seller, $period, $marketplace) as $row) {
            $change = (float) $row['change_raw'];

            if ($change > -2.0) {
                continue;
            }

            $id = 'price_drop|'.$row['id'];
            $createdAt = $this->observedAt($seller, 'prices', $id);

            $alerts[] = $this->make(
                $id,
                AlertType::PriceDrop,
                $change <= -10.0 ? AlertSeverity::Critical : AlertSeverity::Warning,
                __('mypolka.cabinet.alerts.titles.price_drop', [
                    'product' => $row['name'],
                    'percent' => Format::percent(abs($change)),
                ]),
                __('mypolka.cabinet.alerts.descriptions.price_drop', [
                    'price' => $row['price'],
                    'period' => $period->label(),
                ]),
                $createdAt,
                $real ? null : $this->seedResolvedAt($seller, $id, $createdAt),
                $row['marketplace']['key'],
                route('prices.index'),
                'listing',
                $row['id'],
            );
        }

        if ($real) {
            $alerts = array_merge($alerts, $this->syncErrorAlerts($seller, $marketplace));
        } else {
            $accounts = array_values(array_filter(
                $this->data->accounts($seller),
                fn (array $account): bool => $marketplace === null || $account['marketplace'] === $marketplace,
            ));

            if ($accounts !== []) {
                $account = $accounts[abs((int) crc32('sync-owner|'.$seller->id)) % count($accounts)];
                $id = 'sync_error|'.$account['id'];
                $createdAt = $this->generatedAt($seller, $id);

                $alerts[] = $this->make(
                    $id,
                    AlertType::SyncError,
                    AlertSeverity::Critical,
                    __('mypolka.cabinet.alerts.titles.sync_error', ['account' => $account['name']]),
                    __('mypolka.cabinet.alerts.descriptions.sync_error'),
                    $createdAt,
                    $this->seedResolvedAt($seller, $id, $createdAt),
                    $account['marketplace'],
                    null,
                    'account',
                    $account['id'],
                );
            }
        }

        $resolvedState = $real
            ? AlertResolution::query()
                ->whereIn('seller_id', $seller->dataStoreIds())
                ->get()
                ->mapWithKeys(fn (AlertResolution $resolution): array => [$resolution->alert_id => $resolution->resolved_at])
                ->all()
            : $this->state->resolvedAlerts($seller);

        $alerts = array_map(function (array $alert) use ($resolvedState): array {
            if (isset($resolvedState[$alert['id']])) {
                $resolvedAt = $resolvedState[$alert['id']];
                $alert['resolved_at'] = $resolvedAt instanceof CarbonImmutable
                    ? $resolvedAt
                    : CarbonImmutable::parse($resolvedAt);
            }

            return $alert;
        }, $alerts);

        $alerts = array_values(array_filter(
            $alerts,
            fn (array $alert): bool => CarbonImmutable::parse($alert['created_at'])->betweenIncluded($from, $to),
        ));

        if (! $present) {
            return $alerts;
        }

        return array_map(fn (array $alert): array => $this->present($alert), $alerts);
    }

    /**
     * Lightweight counts used by the global navigation counters.
     *
     * @return array{reviews: int, alerts: int}
     */
    public function counts(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        $alerts = $this->alerts($seller, $period, $marketplace, false);

        return [
            'reviews' => $this->reviews->unansweredCountInPeriod($seller, $period, $marketplace),
            'alerts' => count(array_filter(
                $alerts,
                fn (array $alert): bool => $alert['resolved_at'] === null,
            )),
        ];
    }

    public function resolve(Seller $seller, string $alertId, CabinetPeriod $period, ?string $marketplace = null): bool
    {
        $exists = collect($this->alerts($seller, $period, $marketplace))->contains('id', $alertId);

        if (! $exists) {
            return false;
        }

        if ($this->data->realMarketplaces($seller) !== []) {
            AlertResolution::query()->updateOrCreate(
                [
                    'seller_id' => $seller->dataStoreIds()[0] ?? $seller->id,
                    'alert_id' => $alertId,
                ],
                ['resolved_at' => now()],
            );
        } else {
            $this->state->resolveAlert($seller, $alertId);
        }

        $this->cache->invalidateSeller($seller);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function make(
        string $id,
        AlertType $type,
        AlertSeverity $severity,
        string $title,
        string $description,
        CarbonImmutable $createdAt,
        ?CarbonImmutable $resolvedAt,
        ?string $marketplace,
        ?string $actionUrl,
        string $entityType,
        string $entityId,
    ): array {
        return [
            'id' => $id,
            'type' => $type,
            'severity' => $severity,
            'title' => $title,
            'description' => $description,
            'created_at' => $createdAt,
            'resolved_at' => $resolvedAt,
            'marketplace' => $marketplace,
            'action_url' => $actionUrl,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
        ];
    }

    /**
     * @param  array<string, mixed>  $alert
     * @return array<string, mixed>
     */
    private function present(array $alert): array
    {
        /** @var AlertType $type */
        $type = $alert['type'];
        /** @var AlertSeverity $severity */
        $severity = $alert['severity'];
        /** @var CarbonImmutable $createdAt */
        $createdAt = $alert['created_at'];
        /** @var CarbonImmutable|null $resolvedAt */
        $resolvedAt = $alert['resolved_at'];
        $status = $resolvedAt === null ? 'open' : 'resolved';
        $marketplace = $alert['marketplace'] !== null ? $this->data->marketplace($alert['marketplace']) : null;

        return [
            'id' => $alert['id'],
            'type' => [
                'key' => $type->value,
                'label' => $type->label(),
                'badge_class' => BadgeVariants::classes('light', $type->badgeColor(), 'sm'),
            ],
            'severity' => [
                'key' => $severity->value,
                'label' => $severity->label(),
                'badge_class' => BadgeVariants::classes('light', $severity->badgeColor(), 'sm'),
            ],
            'title' => $alert['title'],
            'description' => $alert['description'],
            'marketplace' => $marketplace,
            'created_at' => $createdAt->toDateTimeString(),
            'created_at_timestamp' => $createdAt->getTimestamp(),
            'created_at_formatted' => Format::dateTime($createdAt),
            'resolved' => $resolvedAt !== null,
            'resolved_at' => $resolvedAt?->toDateTimeString(),
            'resolved_at_formatted' => $resolvedAt !== null ? Format::dateTime($resolvedAt) : null,
            'status' => [
                'key' => $status,
                'label' => __('mypolka.cabinet.alerts.statuses.'.$status),
                'badge_class' => BadgeVariants::classes('light', $resolvedAt === null ? 'warning' : 'success', 'sm'),
            ],
            'action_url' => $alert['action_url'],
            'entity_type' => $alert['entity_type'],
            'entity_id' => $alert['entity_id'],
        ];
    }

    private function generatedAt(Seller $seller, string $id): CarbonImmutable
    {
        $seed = (int) crc32('alert-date|'.$seller->id.'|'.$id);
        $now = CarbonImmutable::now();
        $date = $now->subDays($seed % 15)->setTime(8 + ($seed % 9), $seed % 60);

        if ($date->gt($now)) {
            $date = $now->subMinutes(2);
        }

        return $date;
    }

    private function observedAt(Seller $seller, string $type, string $id): CarbonImmutable
    {
        if ($this->data->realMarketplaces($seller) === []) {
            return $this->generatedAt($seller, $id);
        }

        $key = $seller->id.'|'.$type;

        if (isset($this->observedAtCache[$key])) {
            return $this->observedAtCache[$key];
        }

        $run = SyncRun::query()
            ->whereIn('seller_id', $seller->dataStoreIds())
            ->where('type', $type)
            ->whereIn('status', [SyncRun::STATUS_SUCCESS, SyncRun::STATUS_PARTIAL])
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->first();
        $observedAt = $run?->finished_at ?? $run?->created_at;

        return $this->observedAtCache[$key] = $observedAt !== null
            ? CarbonImmutable::instance($observedAt)
            : CarbonImmutable::now();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function syncErrorAlerts(Seller $seller, ?string $marketplace = null): array
    {
        $alerts = [];
        $stores = $seller->isAggregate()
            ? Seller::query()->whereIn('id', $seller->dataStoreIds())->orderBy('id')->get()
            : collect([$seller]);

        foreach ($stores as $store) {
            $storeMarketplace = $this->data->realMarketplace($store);

            if ($storeMarketplace === null) {
                continue;
            }

            if ($marketplace !== null && $storeMarketplace !== $marketplace) {
                continue;
            }

            $configPrefix = $storeMarketplace === 'wildberries' ? 'wb' : 'ozon';

            foreach (array_keys((array) config($configPrefix.'.sync.types', [])) as $type) {
                $run = SyncRun::query()
                    ->where('seller_id', $store->id)
                    ->where('marketplace', $storeMarketplace)
                    ->where('type', $type)
                    ->whereIn('status', [SyncRun::STATUS_SUCCESS, SyncRun::STATUS_PARTIAL, SyncRun::STATUS_FAILED])
                    ->with('latestError')
                    ->orderByDesc('finished_at')
                    ->orderByDesc('id')
                    ->first();

                if ($run === null || ! in_array($run->status, [SyncRun::STATUS_PARTIAL, SyncRun::STATUS_FAILED], true)) {
                    continue;
                }

                $finishedAt = $run->finished_at ?? $run->created_at ?? CarbonImmutable::now();
                $message = $run->error ?: __('mypolka.sync.completedWithErrors');
                $category = $run->latestError?->categoryLabel() ?? __('mypolka.sync.error_categories.unknown');

                $alerts[] = $this->make(
                    'sync_error|run|'.$run->id,
                    AlertType::SyncError,
                    $run->status === SyncRun::STATUS_FAILED ? AlertSeverity::Critical : AlertSeverity::Warning,
                    __('mypolka.cabinet.alerts.titles.sync_error_run', [
                        'account' => $store->store_name,
                        'type' => $run->typeLabel(),
                    ]),
                    __('mypolka.cabinet.alerts.descriptions.sync_error_run', [
                        'category' => $category,
                        'message' => Str::limit((string) $message, 180),
                    ]),
                    CarbonImmutable::instance($finishedAt),
                    null,
                    $storeMarketplace,
                    route('stores.operations', $store),
                    'account',
                    (string) $store->id,
                );
            }
        }

        return $alerts;
    }

    private function seedResolvedAt(Seller $seller, string $id, CarbonImmutable $createdAt): ?CarbonImmutable
    {
        $seed = (int) crc32('alert-resolved|'.$seller->id.'|'.$id);

        if ($seed % 4 !== 0) {
            return null;
        }

        $resolvedAt = $createdAt->addHours(2 + ($seed % 30))->addMinutes($seed % 60);
        $now = CarbonImmutable::now();

        return $resolvedAt->gt($now) ? $now->subMinutes(1) : $resolvedAt;
    }
}
