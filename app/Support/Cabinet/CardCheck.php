<?php

namespace App\Support\Cabinet;

enum CardCheck: string
{
    case Title = 'title';
    case Brand = 'brand';
    case Photo = 'photo';
    case Description = 'description';
    case Characteristics = 'characteristics';
    case Video = 'video';
    case Seo = 'seo';
    case Content = 'content';
    case Barcode = 'barcode';
    case Cost = 'cost';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $check): string => $check->value, self::cases());
    }

    public function label(): string
    {
        return __('mypolka.cabinet.product_cards.checks.'.$this->value);
    }

    public function hint(): string
    {
        return __('mypolka.cabinet.product_cards.hints.'.$this->value);
    }
}
