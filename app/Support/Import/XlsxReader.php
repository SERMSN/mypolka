<?php

namespace App\Support\Import;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Small dependency-free XLSX reader for single-sheet imports.
 */
final class XlsxReader
{
    /**
     * @return list<array<int, string>>
     */
    public static function rows(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('Could not open the XLSX file.');
        }

        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        $workbookXml = $workbookXml === false ? null : $workbookXml;
        $relsXml = $relsXml === false ? null : $relsXml;
        $sheetPath = self::firstSheetPath($workbookXml, $relsXml) ?? 'xl/worksheets/sheet1.xml';
        $sheetXml = $zip->getFromName($sheetPath);
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');

        $zip->close();

        if ($sheetXml === false || $sheetXml === '') {
            throw new RuntimeException('The XLSX file has no readable sheet.');
        }

        $sharedStrings = self::sharedStrings($sharedXml === false ? null : $sharedXml);

        return self::parseSheet($sheetXml, $sharedStrings);
    }

    private static function firstSheetPath(?string $workbookXml, ?string $relsXml): ?string
    {
        if ($workbookXml === null || $relsXml === null) {
            return null;
        }

        $workbook = self::xml($workbookXml);
        $sheets = $workbook->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]') ?: [];

        if ($sheets === []) {
            return null;
        }

        $relationship = $sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $relationshipId = (string) ($relationship['id'] ?? '');

        if ($relationshipId === '') {
            return null;
        }

        $rels = self::xml($relsXml);

        foreach ($rels->xpath('//*[local-name()="Relationship"]') ?: [] as $rel) {
            if ((string) ($rel['Id'] ?? '') !== $relationshipId) {
                continue;
            }

            $target = (string) ($rel['Target'] ?? '');

            if ($target === '') {
                return null;
            }

            if (str_starts_with($target, '/')) {
                return ltrim($target, '/');
            }

            return str_starts_with($target, 'xl/')
                ? $target
                : 'xl/'.ltrim($target, './');
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function sharedStrings(?string $sharedXml): array
    {
        if ($sharedXml === null || $sharedXml === '') {
            return [];
        }

        $shared = self::xml($sharedXml);
        $strings = [];

        foreach ($shared->xpath('//*[local-name()="si"]') ?: [] as $item) {
            $strings[] = self::text($item->xpath('.//*[local-name()="t"]') ?: []);
        }

        return $strings;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return list<array<int, string>>
     */
    private static function parseSheet(string $sheetXml, array $sharedStrings): array
    {
        $sheet = self::xml($sheetXml);
        $rows = [];

        foreach ($sheet->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [] as $index => $rowElement) {
            $rowNumber = (int) ($rowElement['r'] ?? ($index + 1));
            $values = [];
            $nextColumn = 0;

            foreach ($rowElement->xpath('*[local-name()="c"]') ?: [] as $cell) {
                $reference = (string) ($cell['r'] ?? '');
                $column = $reference !== '' ? self::columnIndex($reference) : $nextColumn;
                $nextColumn = $column + 1;
                $type = (string) ($cell['t'] ?? '');
                $value = self::cellValue($cell, $type, $sharedStrings);

                if ($value !== null) {
                    $values[$column] = $value;
                }
            }

            if ($values !== []) {
                ksort($values);
                $rows[$rowNumber] = $values;
            }
        }

        ksort($rows);

        return array_map(static function (array $values): array {
            $highest = max(array_keys($values));
            $row = array_fill(0, $highest + 1, '');

            foreach ($values as $column => $value) {
                $row[$column] = $value;
            }

            return $row;
        }, array_values($rows));
    }

    /**
     * @param  list<string>  $sharedStrings
     */
    private static function cellValue(SimpleXMLElement $cell, string $type, array $sharedStrings): ?string
    {
        if ($type === 'inlineStr') {
            return self::text($cell->xpath('.//*[local-name()="t"]') ?: []);
        }

        $valueNodes = $cell->xpath('*[local-name()="v"]') ?: [];

        if ($valueNodes === []) {
            return null;
        }

        $value = (string) $valueNodes[0];

        if ($type === 's') {
            $index = (int) $value;

            return $sharedStrings[$index] ?? '';
        }

        return $value;
    }

    /**
     * @param  list<SimpleXMLElement>  $nodes
     */
    private static function text(array $nodes): string
    {
        $text = '';

        foreach ($nodes as $node) {
            $text .= (string) $node;
        }

        return $text;
    }

    private static function columnIndex(string $reference): int
    {
        $letters = strtoupper(preg_replace('/[^A-Za-z]/', '', $reference) ?? '');
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }

    private static function xml(string $xml): SimpleXMLElement
    {
        $parsed = simplexml_load_string($xml);

        if ($parsed === false) {
            throw new RuntimeException('The XLSX XML is not valid.');
        }

        return $parsed;
    }
}
