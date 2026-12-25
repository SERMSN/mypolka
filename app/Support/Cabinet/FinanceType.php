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
    case Acquiring = 'acquiring';
    case Other = 'other';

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
            self::Logistics, self::Acquiring => 'info',
            self::Refund, self::Penalty => 'error',
            self::Storage, self::Adjustment, self::Other => 'gray',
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
            self::Acquiring => '#5b8def',
            self::Other => '#94a3b8',
        };
    }

    public static function fromOzonTypeId(int|string|null $typeId): self
    {
        return match ((int) $typeId) {
            1 => self::Sale,
            2 => self::Commission,
            3 => self::Logistics,
            4 => self::Storage,
            5 => self::Refund,
            6 => self::Penalty,
            7 => self::Payout,
            8 => self::Adjustment,
            9 => self::Acquiring,
            default => self::Other,
        };
    }
}
