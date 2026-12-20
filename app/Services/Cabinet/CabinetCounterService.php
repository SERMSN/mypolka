<?php

namespace App\Services\Cabinet;

use App\Models\Seller;
use App\Support\Cabinet\CabinetPeriod;

/**
 * Small navigation counters for the current cabinet filter.
 */
class CabinetCounterService
{
    public function __construct(
        private readonly CabinetReviewService $reviews,
        private readonly CabinetAlertService $alerts,
    ) {}

    /**
     * @return array{reviews: int, alerts: int}
     */
    public function counts(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        $reviews = $this->reviews->rows($seller, $period, $marketplace);
        $alerts = $this->alerts->alerts($seller, $period, $marketplace);

        return [
            'reviews' => count(array_filter($reviews, fn (array $review): bool => ! $review['answered'])),
            'alerts' => count(array_filter($alerts, fn (array $alert): bool => ! $alert['resolved'])),
        ];
    }
}
