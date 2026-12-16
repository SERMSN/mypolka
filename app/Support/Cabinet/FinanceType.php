<?php

namespace App\Support\Cabinet;

enum FinanceType: string
{
    case Sale = 'sale';
    case Commission = 'commission';
    case Logistics = 'logistics';
    case Storage = 'storage';
    case Refund = 'refund';
    case Penalty = 'penalty';
    case Payout = 'payout';
    case Adjustment = 'adjustment';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }

    public function label(): string
    {
        return __('mypolka.cabinet.finance.types.'.$this->value);
    }

    public function description(): string
    {
        return __('mypolka.cabinet.finance.descriptions.'.$this->value);
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Sale, self::Payout => 'success',
            self::Commission => 'warning',
            self::Logistics => 'info',
            self::Refund, self::Penalty => 'error',
            self::Storage, self::Adjustment => 'gray',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Sale => '#12b886',
            self::Commission => '#e6b34a',
            self::Logistics => '#2fa8d8',
            self::Storage => '#a8adb5',
            self::Refund => '#e0665f',
            self::Penalty => '#b3384a',
            self::Payout => '#4f46e5',
            self::Adjustment => '#c9cdd4',
        };
    }
}
