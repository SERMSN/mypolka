<?php

namespace App\Support\Cabinet;

/**
 * Small server-rendered SVG paths for detail modals.
 */
final class Sparkline
{
    /**
     * @param  list<int|float>  $values
     * @return array{width: int, height: int, line: string, area: string, min: float, max: float}
     */
    public static function paths(array $values, int $width = 520, int $height = 110, int $padding = 8): array
    {
        $values = array_map(static fn ($value): float => (float) $value, array_values($values));
        $count = count($values);

        if ($count === 0) {
            return [
                'width' => $width,
                'height' => $height,
                'line' => '',
                'area' => '',
                'min' => 0.0,
                'max' => 0.0,
            ];
        }

        $min = min($values);
        $max = max($values);
        $range = $max - $min;
        $plotWidth = $width - ($padding * 2);
        $plotHeight = $height - ($padding * 2);
        $points = [];

        foreach ($values as $index => $value) {
            $x = $count === 1
                ? $width / 2
                : $padding + (($plotWidth * $index) / ($count - 1));
            $y = $range > 0
                ? $padding + (($max - $value) / $range) * $plotHeight
                : $padding + ($plotHeight / 2);

            $points[] = [round($x, 2), round($y, 2)];
        }

        $line = 'M'.implode(' L', array_map(static fn (array $point): string => $point[0].' '.$point[1], $points));
        $baseline = $height - $padding;
        $first = $points[0];
        $last = $points[count($points) - 1];
        $area = $line.' L'.$last[0].' '.$baseline.' L'.$first[0].' '.$baseline.' Z';

        return [
            'width' => $width,
            'height' => $height,
            'line' => $line,
            'area' => $area,
            'min' => $min,
            'max' => $max,
        ];
    }
}
