<?php

namespace App\Support\Cabinet;

enum ReportType: string
{
    case Orders = 'orders';
    case Products = 'products';
    case Finance = 'finance';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }

    public function label(): string
    {
        return __('mypolka.cabinet.reports.types.'.$this->value.'.label');
    }

    public function description(): string
    {
        return __('mypolka.cabinet.reports.types.'.$this->value.'.description');
    }

    public function sheetName(): string
    {
        return __('mypolka.cabinet.reports.types.'.$this->value.'.sheet');
    }
}
