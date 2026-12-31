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
        private readonly CabinetAlertService $alerts,
    ) {}

    /**
     * @return array{reviews: int, alerts: int}
     */
    public function counts(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        return $this->alerts->counts($seller, $period, $marketplace);
    }
}
