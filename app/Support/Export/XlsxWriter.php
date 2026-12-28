<?php

namespace App\Support\Export;

use RuntimeException;
use ZipArchive;

/**
 * Minimal dependency-free XLSX writer: one sheet with inline string cells.
 */
final class XlsxWriter
{
    /**
     * @param  list<string>  $header
     * @param  iterable<int, array<int, string|int|float|null>>  $rows
     */
    public static function fromRows(array $header, iterable $rows, string $sheetName = 'Report'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');

        if ($path === false) {
            throw new RuntimeException('Could not create a temporary XLSX file.');
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the XLSX archive.');
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypes());
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('xl/workbook.xml', self::workbook($sheetName));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels());
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheet($header, $rows));

        $zip->close();

        $binary = file_get_contents($path);
        @unlink($path);

        if ($binary === false) {
            throw new RuntimeException('Could not read the XLSX archive.');
        }

        return $binary;
    }

    /**
     * @param  list<string>  $header
     * @param  iterable<int, array<int, string|int|float|null>>  $rows
     * @param  int|list<int>  $editableColumn  One column or a list of unlocked columns.
     * @param  list<int>  $hiddenColumns  Zero-based column indexes.
     * @param  array<int, int|float>  $columnWidths  Zero-based widths.
     */
    public static function costTemplate(
        array $header,
        iterable $rows,
        string $sheetName,
        int|array $editableColumn,
        array $hiddenColumns = [],
        array $columnWidths = [],
    ): string {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');

        if ($path === false) {
            throw new RuntimeException('Could not create a temporary XLSX file.');
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the XLSX archive.');
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypes());
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('xl/workbook.xml', self::workbook($sheetName));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels());
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFromString(
            'xl/worksheets/sheet1.xml',
            self::costTemplateSheet($header, $rows, $editableColumn, $hiddenColumns, $columnWidths),
        );

        $zip->close();

        $binary = file_get_contents($path);
        @unlink($path);

        if ($binary === false) {
            throw new RuntimeException('Could not read the XLSX archive.');
        }

        return $binary;
    }

    /**
     * @param  list<string>  $header
     * @param  iterable<int, array<int, string|int|float|null>>  $rows
     * @param  int|list<int>  $editableColumn
     */
    private static function sheet(array $header, iterable $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $xml .= '<cols><col min="1" max="1" width="26" customWidth="1"/><col min="2" max="12" width="22" customWidth="1"/></cols>';
        $xml .= '<sheetData>';

        $rowIndex = 1;
        $xml .= self::row($header, $rowIndex, 1);

        foreach ($rows as $row) {
            $rowIndex++;
            $xml .= self::row(array_values($row), $rowIndex);
        }

        $xml .= '</sheetData></worksheet>';

        return $xml;
    }

    /**
     * @param  array<int, string|int|float|null>  $values
     */
    private static function row(array $values, int $index, int $style = 0): string
    {
        $xml = '<row r="'.$index.'">';

        foreach (array_values($values) as $column => $value) {
            $xml .= self::cell($column, $index, $value, $style);
        }

        return $xml.'</row>';
    }

    /**
     * @param  list<string>  $header
     * @param  iterable<int, array<int, string|int|float|null>>  $rows
     * @param  list<int>  $hiddenColumns
     * @param  array<int, int|float>  $columnWidths
     */
    private static function costTemplateSheet(
        array $header,
        iterable $rows,
        int|array $editableColumn,
        array $hiddenColumns,
        array $columnWidths,
    ): string {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $xml .= '<cols>';

        foreach (array_keys($header) as $column) {
            $width = $columnWidths[$column] ?? 20;
            $hidden = in_array($column, $hiddenColumns, true) ? ' hidden="1"' : '';
            $xml .= '<col min="'.($column + 1).'" max="'.($column + 1).'" width="'.$width.'" customWidth="1"'.$hidden.'/>';
        }

        $xml .= '</cols><sheetData>';

        $rowIndex = 1;
        $xml .= self::templateRow($header, $rowIndex, $editableColumn, true);

        foreach ($rows as $row) {
            $rowIndex++;
            $xml .= self::templateRow(array_values($row), $rowIndex, $editableColumn);
        }

        $xml .= '</sheetData>';
        $xml .= '<sheetProtection sheet="1" objects="1" scenarios="1"/>';
        $xml .= '</worksheet>';

        return $xml;
    }

    /**
     * @param  array<int, string|int|float|null>  $values
     */
    private static function templateRow(array $values, int $index, int|array $editableColumn, bool $header = false): string
    {
        $editableColumns = is_array($editableColumn) ? $editableColumn : [$editableColumn];
        $xml = '<row r="'.$index.'">';

        foreach ($values as $column => $value) {
            $style = $header ? 1 : (in_array($column, $editableColumns, true) ? 2 : 0);
            $xml .= self::cell($column, $index, $value, $style);
        }

        return $xml.'</row>';
    }

    private static function cell(int $column, int $row, string|int|float|null $value, int $style = 0): string
    {
        $reference = self::columnName($column + 1).$row;
        $styleAttr = $style > 0 ? ' s="'.$style.'"' : '';

        return '<c r="'.$reference.'" t="inlineStr"'.$styleAttr.'><is><t xml:space="preserve">'
            .htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            .'</t></is></c>';
    }

    private static function columnName(int $index): string
    {
        $name = '';

        while ($index > 0) {
            $index--;
            $name = chr(65 + $index % 26).$name;
            $index = intdiv($index, 26);
        }

        return $name;
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private static function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private static function workbook(string $sheetName): string
    {
        $name = htmlspecialchars(mb_substr($sheetName, 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$name.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private static function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF2F4F7"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFEFF6FF"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="1" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="2" borderId="0" xfId="0" applyFill="1" applyProtection="1">'
            .'<protection locked="0"/></xf></cellXfs>'
            .'</styleSheet>';
    }
}
