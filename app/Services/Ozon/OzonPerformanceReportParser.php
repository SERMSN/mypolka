<?php

namespace App\Services\Ozon;

use Carbon\CarbonImmutable;
use ZipArchive;

/**
 * Parses Ozon Performance statistics reports: a single CSV or a ZIP of per-campaign CSVs.
 */
class OzonPerformanceReportParser
{
    /**
     * @param  list<string>  $campaignIds
     * @return array<string, list<array{date: string, impressions: int, clicks: int, spend: float, orders: int, revenue: float}>>
     */
    public function parse(string $body, string $contentType, array $campaignIds): array
    {
        if (trim($body) === '') {
            return [];
        }

        if (str_contains(strtolower($contentType), 'zip') || str_starts_with($body, "PK\x03\x04")) {
            return $this->parseZip($body);
        }

        $rows = $this->parseCsv($body);

        if ($rows === []) {
            return [];
        }

        if (count($campaignIds) === 1) {
            return [(string) $campaignIds[0] => $rows];
        }

        $campaignId = $this->campaignIdFromCsv($body);

        return $campaignId !== '' ? [$campaignId => $rows] : [];
    }

    /**
     * @return list<array{date: string, impressions: int, clicks: int, spend: float, orders: int, revenue: float}>
     */
    public function parseCsv(string $csv): array
    {
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1251');
        }

        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return [];
        }

        fwrite($stream, $csv);
        rewind($stream);

        $map = null;
        $rows = [];

        while (($cells = fgetcsv($stream, 0, ';', '"', '')) !== false) {
            if ($cells === [null] || $cells === []) {
                continue;
            }

            if ($map === null) {
                $map = $this->mapHeader($cells);

                continue;
            }

            $date = $this->date($cells[$map['date']] ?? null);

            if ($date === null) {
                continue;
            }

            $rows[] = [
                'date' => $date,
                'impressions' => max(0, (int) $this->number($cells[$map['impressions']] ?? null)),
                'clicks' => max(0, (int) $this->number($cells[$map['clicks']] ?? null)),
                'spend' => max(0.0, $this->number($cells[$map['spend']] ?? null)),
                'orders' => $map['orders'] !== null
                    ? max(0, (int) $this->number($cells[$map['orders']] ?? null))
                    : 0,
                'revenue' => max(0.0, $this->number($cells[$map['revenue']] ?? null)),
            ];
        }

        fclose($stream);

        return $rows;
    }

    /**
     * @return array<string, list<array{date: string, impressions: int, clicks: int, spend: float, orders: int, revenue: float}>>
     */
    private function parseZip(string $body): array
    {
        $path = tempnam(sys_get_temp_dir(), 'ozon-performance-');

        if ($path === false) {
            throw new OzonApiException(0, __('mypolka.ozon.reportFailed'));
        }

        file_put_contents($path, $body);
        $archive = new ZipArchive;
        $opened = false;
        $result = [];

        try {
            if ($archive->open($path) !== true) {
                throw new OzonApiException(0, __('mypolka.ozon.reportFailed'));
            }

            $opened = true;

            for ($index = 0; $index < $archive->numFiles; $index++) {
                $name = (string) $archive->getNameIndex($index);

                if ($name === '' || str_ends_with($name, '/')) {
                    continue;
                }

                $campaignId = $this->campaignIdFromFilename($name);
                $content = $archive->getFromName($name);

                if ($campaignId === '' || ! is_string($content)) {
                    continue;
                }

                $rows = $this->parseCsv($content);

                if ($rows !== []) {
                    $result[$campaignId] = $rows;
                }
            }
        } finally {
            if ($opened) {
                $archive->close();
            }

            @unlink($path);
        }

        return $result;
    }

    /**
     * @param  list<string|null>  $cells
     * @return array{date: int, impressions: int, clicks: int, spend: int, orders: int|null, revenue: int}|null
     */
    private function mapHeader(array $cells): ?array
    {
        $map = [
            'date' => null,
            'impressions' => null,
            'clicks' => null,
            'spend' => null,
            'orders' => null,
            'revenue' => null,
        ];

        foreach ($cells as $index => $cell) {
            $value = mb_strtolower(trim((string) $cell));

            if ($value === '') {
                continue;
            }

            if ($map['date'] === null && (str_contains($value, 'дата') || str_contains($value, 'date'))) {
                $map['date'] = $index;
            } elseif ($map['impressions'] === null && (str_contains($value, 'показ') || str_contains($value, 'impression'))) {
                $map['impressions'] = $index;
            } elseif ($map['clicks'] === null && (str_contains($value, 'клик') || str_contains($value, 'click'))) {
                $map['clicks'] = $index;
            } elseif ($map['spend'] === null && (str_contains($value, 'расход') || str_contains($value, 'spend'))) {
                $map['spend'] = $index;
            } elseif ($map['orders'] === null && (str_contains($value, 'заказ') || str_contains($value, 'order'))) {
                $map['orders'] = $index;
            } elseif ($map['revenue'] === null && (str_contains($value, 'выруч') || str_contains($value, 'revenue'))) {
                $map['revenue'] = $index;
            }
        }

        if ($map['date'] === null
            || $map['impressions'] === null
            || $map['clicks'] === null
            || $map['spend'] === null
            || $map['revenue'] === null) {
            return null;
        }

        return $map;
    }

    private function campaignIdFromCsv(string $csv): string
    {
        $firstLine = strtok($csv, "\r\n") ?: '';

        if (preg_match('/№\s*(\d+)/u', $firstLine, $matches) === 1) {
            return $matches[1];
        }

        if (preg_match('/(\d{4,})/', $firstLine, $matches) === 1) {
            return $matches[1];
        }

        return '';
    }

    private function campaignIdFromFilename(string $name): string
    {
        if (preg_match('/(\d+)/', basename($name), $matches) === 1) {
            return $matches[1];
        }

        return '';
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        foreach (['Y-m-d', 'd.m.Y', 'd/m/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat($format, $value);
            } catch (\Throwable) {
                continue;
            }

            if ($date !== false && $date->format($format) === $value) {
                return $date->toDateString();
            }
        }

        return null;
    }

    private function number(mixed $value): float
    {
        if ($value === null) {
            return 0.0;
        }

        $value = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim((string) $value));
        $value = preg_replace('/[^0-9,.\-]/', '', $value) ?? '';
        $value = str_contains($value, ',') && str_contains($value, '.')
            ? str_replace('.', '', $value)
            : $value;
        $value = str_replace(',', '.', $value);

        return is_numeric($value) ? (float) $value : 0.0;
    }
}
