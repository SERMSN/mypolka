<?php

namespace App\Support\Cabinet;

enum AdType: string
{
    case Search = 'search';
    case Auto = 'auto';
    case Banner = 'banner';
    case Sku = 'sku';
    case SearchPromo = 'search_promo';
    case VideoBanner = 'video_banner';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }

    /**
     * @return list<self>
     */
    public static function demoCases(): array
    {
        return [self::Search, self::Auto, self::Banner];
    }

    public static function fromOzonType(string $type): self
    {
        return match (strtoupper(trim($type))) {
            'SKU' => self::Sku,
            'SEARCH_PROMO' => self::SearchPromo,
            'BANNER' => self::Banner,
            'VIDEO_BANNER' => self::VideoBanner,
            default => self::Other,
        };
    }

    /**
     * WB campaigns use placement lists; type 8 is the automatic campaign.
     *
     * @param  array<int, string>|string|null  $placements
     */
    public static function fromWbPlacements(array|string|null $placements, int|string|null $typeId = null): self
    {
        $values = array_map(
            static fn ($placement): string => mb_strtolower(trim((string) $placement)),
            is_array($placements) ? $placements : ($placements !== null ? [$placements] : []),
        );
        $placement = $values[0] ?? '';

        return match ($placement) {
            'search' => self::Search,
            'recommendations', 'recommendation' => self::Banner,
            'combined' => self::Auto,
            default => match ((int) $typeId) {
                8 => self::Auto,
                9 => self::Search,
                default => self::Other,
            },
        };
    }

    public function label(): string
    {
        return __('mypolka.cabinet.advertising.types.'.$this->value);
    }
}
