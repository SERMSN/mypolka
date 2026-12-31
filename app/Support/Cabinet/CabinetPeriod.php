<?php

namespace App\Support\Cabinet;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Period presets for the seller cabinet filter.
 *
 * Rolling windows include today. Calendar presets run from the beginning of
 * the current month, quarter or year through today.
 */
enum CabinetPeriod: string
{
    case Day = '1d';
    case Week7 = '7d';
    case Week14 = '14d';
    case Month = 'month';
    case Quarter = 'quarter';
    case Days90 = '90d';
    case Year = 'year';

    public const DEFAULT_VALUE = 'month';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $period): string => $period->value, self::cases());
    }

    public static function default(): self
    {
        return self::Month;
    }

    public static function fromValue(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::default();
    }

    public function label(): string
    {
        return __('mypolka.cabinet.periods.'.$this->value);
    }

    public function isHourly(): bool
    {
        return $this === self::Day;
    }

    public function granularity(): string
    {
        return $this->isHourly() ? 'hour' : 'day';
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(?CarbonInterface $now = null): array
    {
        $now = $now ? CarbonImmutable::instance($now) : CarbonImmutable::now(config('app.timezone'));
        $end = $now->endOfDay();

        $start = match ($this) {
            self::Day => $now->startOfDay(),
            self::Week7 => $now->subDays(6)->startOfDay(),
            self::Week14 => $now->subDays(13)->startOfDay(),
            self::Month => $now->startOfMonth()->startOfDay(),
            self::Quarter => $now->startOfQuarter()->startOfDay(),
            self::Days90 => $now->subDays(89)->startOfDay(),
            self::Year => $now->startOfYear()->startOfDay(),
        };

        return [$start, $end];
    }

    /**
     * The equal-length window immediately before the current one.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function previousRange(?CarbonInterface $now = null): array
    {
        [$from, $to] = $this->range($now);

        $days = (int) $from->diffInDays($to->startOfDay()) + 1;
        $previousEnd = $from->subDay()->endOfDay();
        $previousStart = $previousEnd->subDays($days - 1)->startOfDay();

        return [$previousStart, $previousEnd];
    }
}
