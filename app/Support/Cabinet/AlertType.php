<?php

namespace App\Support\Cabinet;

enum AlertType: string
{
    case StockLow = 'stock_low';
    case AdDrr = 'ad_drr';
    case ReviewUnanswered = 'review_unanswered';
    case PriceDrop = 'price_drop';
    case SyncError = 'sync_error';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }

    public function label(): string
    {
        return __('mypolka.cabinet.alerts.types.'.$this->value);
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::StockLow, self::SyncError => 'error',
            self::AdDrr, self::PriceDrop => 'warning',
            self::ReviewUnanswered => 'info',
        };
    }
}
