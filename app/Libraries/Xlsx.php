<?php

namespace App\Libraries;

use DateTimeImmutable;
use RuntimeException;
use ZipArchive;

/**
 * Writes Excel files (.xlsx): a sheet for each table. Texts are written as
 * texts, so that one starting with "=" never becomes a formula.
 */
class Xlsx
{
    /**
     * Column type => [style of a normal cell, style of a bold cell, width].
     * The styles are the cellXfs in styles().
     */
    private const TYPES = [
        'text'    => [0, 1, 28],
        'money'   => [2, 3, 16],
        'date'    => [4, 4, 13],
        'number'  => [5, 6, 11],
        'percent' => [7, 7, 11],
    ];

    /**
     * @param list<ReportTable> $tables
     */
    public static function fromTables(array $tables): string
    {
        $sheets = [];
        $names  = [];

        foreach ($tables as $table) {
            $name = $short = mb_substr(trim(preg_replace('~[\[\]:*?/\\\\]~', ' ', $table->title)) ?: 'Sheet', 0, 28);
            for ($n = 2; in_array(mb_strtolower($name), $names, true); $n++) {
                $name = "{$short} {$n}";
            }
            $names[]       = mb_strtolower($name);
            $sheets[$name] = self::sheet($table);
        }

        $path = tempnam(sys_get_temp_dir(), 'xls');
        $zip  = new ZipArchive();

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The Excel file could not be made.');
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $n   = count($sheets);
        $all = static fn (string $part): string => implode('', array_map(static fn (int $i): string => sprintf($part, $i), range(1, $n)));

        $zip->addFromString('[Content_Types].xml', $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $all('<Override PartName="/xl/worksheets/sheet%1$d.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>') . '</Types>');
        $zip->addFromString('_rels/.rels', $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $all('<Relationship Id="rId%1$d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet%1$d.xml"/>')
            . '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $xml . self::styles());

        $list = '';
        foreach (array_keys($sheets) as $i => $name) {
            $list .= '<sheet name="' . self::escape((string) $name) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $xml . $sheets[$name]);
        }
        $zip->addFromString('xl/workbook.xml', $xml . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $list . '</sheets></workbook>');
        $zip->close();

        $content = file_get_contents($path);
        unlink($path);

        return $content;
    }

    private static function sheet(ReportTable $table): string
    {
        $cols  = '';
        $lines = [[array_keys($table->columns), array_fill(0, count($table->columns), 'text'), true]];

        foreach (array_values($table->columns) as $i => $type) {
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . self::TYPES[$type][2] . '" customWidth="1"/>';
        }
        foreach ($table->rows as $row) {
            $lines[] = [$row->cells, $table->types($row), $row->kind !== ''];
        }

        $rows = '';
        foreach ($lines as $r => [$cells, $types, $bold]) {
            $rows .= '<row r="' . ($r + 1) . '">';
            foreach ($cells as $i => $value) {
                $rows .= self::cell(self::column($i) . ($r + 1), $value, $types[$i], $bold);
            }
            $rows .= '</row>';
        }

        return '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . "<cols>{$cols}</cols><sheetData>{$rows}</sheetData></worksheet>";
    }

    private static function cell(string $at, mixed $value, string $type, bool $bold): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $style = self::TYPES[$type][$bold ? 1 : 0];

        if ($type === 'date') {
            // Excel counts the days since 30 December 1899.
            return "<c r=\"{$at}\" s=\"{$style}\"><v>" . (new DateTimeImmutable('1899-12-30'))->diff(new DateTimeImmutable(substr((string) $value, 0, 10)))->days . '</v></c>';
        }
        if ($type !== 'text' && is_numeric($value)) {
            return "<c r=\"{$at}\" s=\"{$style}\"><v>" . round((float) $value, 4) . '</v></c>';
        }

        return "<c r=\"{$at}\" s=\"" . ($bold ? 1 : 0) . '" t="inlineStr"><is><t xml:space="preserve">' . self::escape((string) $value) . '</t></is></c>';
    }

    /**
     * 0 => A, 25 => Z, 26 => AA.
     */
    private static function column(int $index): string
    {
        return ($index >= 26 ? self::column(intdiv($index, 26) - 1) : '') . chr(65 + $index % 26);
    }

    /**
     * Also without the control characters that XML does not allow, and no
     * longer than a cell can hold.
     */
    private static function escape(string $text): string
    {
        return htmlspecialchars(mb_substr(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text)), 0, 32767), ENT_XML1 | ENT_QUOTES);
    }

    private static function styles(): string
    {
        $xf = static fn (int $format, int $font = 0): string => "<xf numFmtId=\"{$format}\" fontId=\"{$font}\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyNumberFormat=\"1\" applyFont=\"1\"/>";

        return '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2"><numFmt numFmtId="164" formatCode="d mmm yyyy"/><numFmt numFmtId="165" formatCode="#,##0.##"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            // text, bold text, money, bold money, date, number, bold number, percent
            . '<cellXfs count="8">' . $xf(0) . $xf(0, 1) . $xf(4) . $xf(4, 1) . $xf(164) . $xf(165) . $xf(165, 1) . $xf(10) . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }
}
