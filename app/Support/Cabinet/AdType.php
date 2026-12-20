<?php

namespace App\Support\Cabinet;

enum AdType: string
{
    case Search = 'search';
    case Auto = 'auto';
    case Banner = 'banner';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }

    public function label(): string
    {
        return __('mypolka.cabinet.advertising.types.'.$this->value);
    }
}
