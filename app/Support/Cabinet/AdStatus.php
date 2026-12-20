<?php

namespace App\Support\Cabinet;

enum AdStatus: string
{
    case Active = 'active';
    case Paused = 'paused';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }

    public function label(): string
    {
        return __('mypolka.cabinet.advertising.statuses.'.$this->value);
    }

    public function badgeColor(): string
    {
        return $this === self::Active ? 'success' : 'gray';
    }
}
