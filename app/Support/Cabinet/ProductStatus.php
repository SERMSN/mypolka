<?php

namespace App\Support\Cabinet;

enum ProductStatus: string
{
    case Active = 'active';
    case OutOfStock = 'out_of_stock';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }

    public function label(): string
    {
        return __('mypolka.cabinet.products.statuses.'.$this->value);
    }

    public function badgeColor(): string
    {
        return $this === self::Active ? 'success' : 'warning';
    }
}
