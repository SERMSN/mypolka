<?php

namespace App\Support\Cabinet;

enum CardQualityStatus: string
{
    case Good = 'good';
    case Average = 'average';
    case Bad = 'bad';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }

    public static function fromRating(int $rating): self
    {
        return match (true) {
            $rating >= 80 => self::Good,
            $rating >= 55 => self::Average,
            default => self::Bad,
        };
    }

    public function label(): string
    {
        return __('mypolka.cabinet.product_cards.statuses.'.$this->value);
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Good => 'success',
            self::Average => 'warning',
            self::Bad => 'error',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Good => '#12B76A',
            self::Average => '#F0A028',
            self::Bad => '#F04438',
        };
    }
}
