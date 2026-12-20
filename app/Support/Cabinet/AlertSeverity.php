<?php

namespace App\Support\Cabinet;

enum AlertSeverity: string
{
    case Info = 'info';
    case Warning = 'warning';
    case Critical = 'critical';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $severity): string => $severity->value, self::cases());
    }

    public function label(): string
    {
        return __('mypolka.cabinet.alerts.severities.'.$this->value);
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Info => 'info',
            self::Warning => 'warning',
            self::Critical => 'error',
        };
    }
}
