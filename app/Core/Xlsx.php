<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use ZipArchive;

/** Minimal OpenXML workbook reader/writer — no external packages. */
final class Xlsx
{
    /**
     * @return list<list<string>>
     */
    public static function read(string $path): array
    {
        if (!is_file($path)) {
            throw new RuntimeException('File Excel non trovato.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('File Excel non valido.');
        }
        $shared = self::readSharedStrings($zip);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml === false) {
            // Primo foglio dichiarato nel workbook.
            $sheetXml = self::firstWorksheetXml($zip);
        }
        $zip->close();
        if ($sheetXml === false || $sheetXml === '') {
            throw new RuntimeException('Foglio Excel non leggibile.');
        }

        return self::parseSheetXml($sheetXml, $shared);
    }

    /**
     * @param list<string> $headers
     * @param list<list<scalar|null>> $rows
     */
    public static function build(array $headers, array $rows, string $sheetName = 'Foglio1'): string
    {
        $sheetName = self::safeSheetName($sheetName);
        $tmp = tempnam(sys_get_temp_dir(), 'fpxlsx');
        if ($tmp === false) {
            throw new RuntimeException('Impossibile creare il file Excel.');
        }
        $path = $tmp . '.xlsx';
        @unlink($tmp);

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossibile aprire l’archivio Excel.');
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypes());
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('xl/workbook.xml', self::workbook($sheetName));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels());
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheet($headers, $rows));
        $zip->close();

        $binary = (string) file_get_contents($path);
        @unlink($path);

        return $binary;
    }

    /** @param list<string> $headers @param list<list<scalar|null>> $rows */
    private static function sheet(array $headers, array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>';
        $xml .= self::row(1, $headers, true);
        $r = 2;
        foreach ($rows as $row) {
            $xml .= self::row($r, $row, false);
            $r++;
        }
        $xml .= '</sheetData></worksheet>';

        return $xml;
    }

    /** @param list<scalar|null> $cells */
    private static function row(int $rowNum, array $cells, bool $header): string
    {
        $xml = '<row r="' . $rowNum . '">';
        foreach (array_values($cells) as $index => $value) {
            $ref = self::col($index) . $rowNum;
            if (is_int($value) || is_float($value)) {
                $xml .= '<c r="' . $ref . '"' . ($header ? ' s="1"' : '') . '><v>' . self::number($value) . '</v></c>';
                continue;
            }
            $text = $value === null ? '' : (string) $value;
            $xml .= '<c r="' . $ref . '" t="inlineStr"' . ($header ? ' s="1"' : '') . '>'
                . '<is><t xml:space="preserve">' . self::xml($text) . '</t></is></c>';
        }

        return $xml . '</row>';
    }

    private static function col(int $index): string
    {
        $index++;
        $name = '';
        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)) . $name;
            $index = intdiv($index, 26);
        }

        return $name;
    }

    private static function number(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.') ?: '0';
    }

    private static function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function safeSheetName(string $name): string
    {
        $name = trim(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $name) ?? 'Foglio1');
        if ($name === '') {
            $name = 'Foglio1';
        }

        return mb_substr($name, 0, 31);
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbook(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::xml($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private static function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
            . '<borders count="1"><border/></borders>'
            . '<cellStyleXfs count="1"><xf/></cellStyleXfs>'
            . '<cellXfs count="2"><xf/><xf fontId="1" applyFont="1"/></cellXfs>'
            . '</styleSheet>';
    }

    /** @return list<string> */
    private static function readSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false || $xml === '') {
            return [];
        }
        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($doc === false) {
            return [];
        }
        $out = [];
        foreach ($doc->xpath('//*[local-name()="si"]') ?: [] as $si) {
            $parts = [];
            foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                $parts[] = (string) $t;
            }
            $out[] = implode('', $parts);
        }

        return $out;
    }

    private static function firstWorksheetXml(ZipArchive $zip): string|false
    {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $name) === 1) {
                return $zip->getFromIndex($i);
            }
        }

        return false;
    }

    /**
     * @param list<string> $shared
     * @return list<list<string>>
     */
    private static function parseSheetXml(string $xml, array $shared): array
    {
        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($doc === false) {
            throw new RuntimeException('Contenuto foglio Excel non valido.');
        }
        $rows = [];
        foreach ($doc->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [] as $row) {
            $cells = [];
            $maxIndex = -1;
            foreach ($row->xpath('./*[local-name()="c"]') ?: [] as $cell) {
                $ref = (string) ($cell['r'] ?? '');
                $index = self::colIndexFromRef($ref);
                if ($index < 0) {
                    $index = $maxIndex + 1;
                }
                while ($maxIndex < $index - 1) {
                    $cells[++$maxIndex] = '';
                }
                $cells[$index] = self::cellValue($cell, $shared);
                $maxIndex = max($maxIndex, $index);
            }
            if ($cells === []) {
                continue;
            }
            ksort($cells);
            $rows[] = array_values($cells);
        }

        return $rows;
    }

    /** @param list<string> $shared */
    private static function cellValue(\SimpleXMLElement $cell, array $shared): string
    {
        $type = (string) ($cell['t'] ?? '');
        if ($type === 'inlineStr') {
            $parts = [];
            foreach ($cell->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                $parts[] = (string) $t;
            }

            return trim(implode('', $parts));
        }
        $raw = '';
        foreach ($cell->xpath('./*[local-name()="v"]') ?: [] as $v) {
            $raw = trim((string) $v);
            break;
        }
        if ($raw === '') {
            return '';
        }
        if ($type === 's') {
            $idx = (int) $raw;

            return $shared[$idx] ?? '';
        }
        if ($type === 'b') {
            return $raw === '1' ? '1' : '0';
        }

        return $raw;
    }

    private static function colIndexFromRef(string $ref): int
    {
        if (preg_match('/^([A-Z]+)/i', $ref, $m) !== 1) {
            return -1;
        }
        $letters = strtoupper($m[1]);
        $n = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $n = $n * 26 + (ord($letters[$i]) - 64);
        }

        return $n - 1;
    }
}
