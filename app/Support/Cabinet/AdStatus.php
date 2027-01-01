<?php

namespace App\Support\Cabinet;

enum AdStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Inactive = 'inactive';
    case Stopped = 'stopped';
    case Archived = 'archived';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }

    public static function fromOzonStatus(string $status): self
    {
        return match (strtoupper(trim($status))) {
            'CAMPAIGN_STATE_RUNNING' => self::Active,
            'CAMPAIGN_STATE_PAUSED' => self::Paused,
            'CAMPAIGN_STATE_STOPPED' => self::Stopped,
            'CAMPAIGN_STATE_ARCHIVED' => self::Archived,
            'CAMPAIGN_STATE_INACTIVE' => self::Inactive,
            default => self::Inactive,
        };
    }

    public static function fromWbStatus(int|string|null $status): self
    {
        if (is_string($status)) {
            $type = self::tryFrom(mb_strtolower(trim($status)));

            if ($type !== null) {
                return $type;
            }
        }

        return match ((int) $status) {
            9 => self::Active,
            11 => self::Paused,
            7, -1 => self::Archived,
            8 => self::Stopped,
            4 => self::Inactive,
            default => self::Inactive,
        };
    }

    public function label(): string
    {
        return __('mypolka.cabinet.advertising.statuses.'.$this->value);
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Inactive => 'warning',
            self::Stopped => 'error',
            self::Paused, self::Archived => 'gray',
        };
    }
}
