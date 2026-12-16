<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Generates clean, human-readable, Excel-ready CSV and native XLSX documents.
 *
 * Prepends UTF-8 BOM, enforces CRLF line endings, normalizes cell spacing/newlines,
 * guards against spreadsheet formula injection, and provides structured blocks
 * (Title, Metadata, Section Headings, Blank Separators, Headers, and Summary rows).
 */
final class CsvExporter
{
    /** @var list<list<string>> */
    private array $rows = [];

    /** @var list<'title'|'subtitle'|'meta'|'section'|'header'|'data'|'summary'|'blank'> */
    private array $rowKinds = [];

    public static function make(): self
    {
        return new self;
    }

    public function addTitle(string $title, ?string $subtitle = null): self
    {
        $this->rows[] = ['UTeM Micro-Credential Management System (MCMS) - '.$title];
        $this->rowKinds[] = 'title';
        if ($subtitle !== null && trim($subtitle) !== '') {
            $this->rows[] = [trim($subtitle)];
            $this->rowKinds[] = 'subtitle';
        }

        return $this;
    }

    /**
     * Add key-value metadata lines ("Label, Value").
     *
     * @param  array<string, scalar|null>  $pairs
     */
    public function addMeta(array $pairs): self
    {
        foreach ($pairs as $label => $value) {
            $val = $value === null || $value === '' ? '-' : (string) $value;
            $this->rows[] = [(string) $label, $val];
            $this->rowKinds[] = 'meta';
        }

        return $this;
    }

    public function addBlankRow(): self
    {
        $this->rows[] = [''];
        $this->rowKinds[] = 'blank';

        return $this;
    }

    public function addSectionHeading(string $heading): self
    {
        $this->rows[] = ['['.trim($heading).']'];
        $this->rowKinds[] = 'section';

        return $this;
    }

    /**
     * @param  array<int, scalar|null>  $headers
     */
    public function addHeaders(array $headers): self
    {
        $this->rows[] = array_map(fn ($v) => (string) ($v ?? ''), array_values($headers));
        $this->rowKinds[] = 'header';

        return $this;
    }

    /**
     * @param  array<int|string, scalar|null>  $values
     */
    public function addRow(array $values): self
    {
        $this->rows[] = array_map(fn ($v) => $v === null ? '' : (string) $v, array_values($values));
        $this->rowKinds[] = 'data';

        return $this;
    }

    /**
     * @param  iterable<int, array<int|string, scalar|null>>  $rows
     */
    public function addRows(iterable $rows): self
    {
        foreach ($rows as $row) {
            $this->addRow($row);
        }

        return $this;
    }

    /**
     * @param  array<int|string, scalar|null>  $values
     */
    public function addSummaryRow(array $values): self
    {
        $this->addRow($values);
        $this->rowKinds[count($this->rowKinds) - 1] = 'summary';

        return $this;
    }

    public function toString(): string
    {
        $stream = fopen('php://temp', 'r+');
        foreach ($this->rows as $row) {
            $clean = array_map(fn (string $cell) => self::sanitizeCell($cell), $row);
            fputcsv($stream, $clean, ',', '"', '');
        }
        rewind($stream);
        $raw = (string) stream_get_contents($stream);
        fclose($stream);

        // Normalize to strict CRLF and prepend UTF-8 BOM for clean Excel Unicode rendering.
        $crlf = str_replace(["\r\n", "\r"], "\n", $raw);
        $crlf = str_replace("\n", "\r\n", $crlf);

        return "\xEF\xBB\xBF".$crlf;
    }

    public function toResponse(string $filename): Response
    {
        $safeName = str_replace('"', '', $filename);

        return response($this->toString(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
        ]);
    }

    public function toStreamedResponse(string $filename): StreamedResponse
    {
        $safeName = str_replace('"', '', $filename);
        $payload = $this->toString();

        return response()->streamDownload(function () use ($payload): void {
            echo $payload;
        }, $safeName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function toXlsxBytes(string $sheetTitle = 'MCMS Export'): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'mcms_xlsx_');
        if ($tmpPath === false) {
            throw new RuntimeException('Unable to allocate temporary file for XLSX generation.');
        }

        $safeSheet = trim(preg_replace('/[:\\\\\/?*\[\]]+/', ' ', $sheetTitle) ?: 'MCMS Export');
        $safeSheet = mb_substr($safeSheet, 0, 31) ?: 'MCMS Export';

        try {
            $zip = new ZipArchive;
            if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to create XLSX archive.');
            }

            $zip->addFromString('[Content_Types].xml', self::contentTypesXml());
            $zip->addFromString('_rels/.rels', self::rootRelsXml());
            $zip->addFromString('xl/workbook.xml', self::workbookXml($safeSheet));
            $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml());
            $zip->addFromString('xl/styles.xml', self::stylesXml());
            $zip->addFromString('xl/worksheets/sheet1.xml', $this->sheetXml());
            $zip->close();

            $bytes = file_get_contents($tmpPath);
            if ($bytes === false) {
                throw new RuntimeException('Unable to read generated XLSX archive.');
            }

            return $bytes;
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    public function toXlsxResponse(string $filename, string $sheetTitle = 'MCMS Export'): Response
    {
        $safeName = str_replace('"', '', $filename);
        if (! str_ends_with(strtolower($safeName), '.xlsx')) {
            $safeName = preg_replace('/\.csv$/i', '', $safeName).'.xlsx';
        }

        return response($this->toXlsxBytes($sheetTitle), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
        ]);
    }

    private function sheetXml(): string
    {
        $maxCols = 1;
        foreach ($this->rows as $row) {
            $maxCols = max($maxCols, count($row));
        }

        $colWidths = array_fill(0, $maxCols, 14);
        foreach ($this->rows as $rIdx => $row) {
            $kind = $this->rowKinds[$rIdx] ?? 'data';
            if (in_array($kind, ['title', 'subtitle', 'section', 'blank'], true)) {
                continue;
            }
            foreach ($row as $cIdx => $rawVal) {
                $clean = self::xmlSafeText($rawVal);
                $lines = explode("\n", $clean);
                $longest = 0;
                foreach ($lines as $line) {
                    $longest = max($longest, mb_strlen($line));
                }
                $pad = $kind === 'header' ? 7 : 5;
                $w = max(14, min(48, $longest + $pad));
                if ($w > $colWidths[$cIdx]) {
                    $colWidths[$cIdx] = $w;
                }
            }
        }

        $colsXml = '<cols>';
        foreach ($colWidths as $cIdx => $width) {
            $colNum = $cIdx + 1;
            $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$width.'" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $sheetData = '<sheetData>';
        foreach ($this->rows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $kind = $this->rowKinds[$rIdx] ?? 'data';

            if ($kind === 'blank') {
                $sheetData .= '<row r="'.$rowNum.'" ht="12" customHeight="1"/>';
                continue;
            }

            $maxLines = 1;
            foreach ($row as $cIdx => $rawVal) {
                $clean = self::xmlSafeText($rawVal);
                $colW = max(12, $colWidths[$cIdx] - 3);
                $lineCount = 0;
                foreach (explode("\n", $clean) as $part) {
                    $lineCount += max(1, (int) ceil(max(1, mb_strlen($part)) / $colW));
                }
                $maxLines = max($maxLines, $lineCount);
            }

            $ht = match ($kind) {
                'title' => 26,
                'header' => max(24, 15 * $maxLines + 8),
                'section' => 22,
                default => max(20, 15 * $maxLines + 6),
            };

            $sheetData .= '<row r="'.$rowNum.'" ht="'.$ht.'" customHeight="1">';
            foreach ($row as $cIdx => $rawVal) {
                $cellRef = self::xlsxColName($cIdx).$rowNum;
                $val = self::sanitizeCell((string) $rawVal);
                $safe = self::xmlEscape(self::xmlSafeText($val));

                $styleIdx = match ($kind) {
                    'title' => 1,
                    'subtitle' => 2,
                    'meta' => $cIdx === 0 ? 3 : 6,
                    'section' => 4,
                    'header' => 5,
                    'summary' => 7,
                    default => 6,
                };

                if ($safe === '') {
                    $sheetData .= '<c r="'.$cellRef.'" s="'.$styleIdx.'"/>';
                } else {
                    $sheetData .= '<c r="'.$cellRef.'" t="inlineStr" s="'.$styleIdx.'"><is><t xml:space="preserve">'.$safe.'</t></is></c>';
                }
            }
            $sheetData .= '</row>';
        }
        $sheetData .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"/></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="20"/>'
            .$colsXml
            .$sheetData
            .'</worksheet>';
    }

    private static function xlsxColName(int $index): string
    {
        $name = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $name = chr(65 + $rem).$name;
            $n = intdiv($n - 1, 26);
        }

        return $name;
    }

    private static function xmlSafeText(string $value): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $value);

        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $normalized) ?? '';
    }

    private static function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function contentTypesXml(): string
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

    private static function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private static function workbookXml(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::xmlEscape($sheetName).'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private static function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="6">'
            .'<font><sz val="10"/><color rgb="FF111827"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FF0B1A3D"/><name val="Calibri"/></font>'
            .'<font><i/><sz val="10"/><color rgb="FF475569"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FF0052FF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="6">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF0B1A3D"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFEDF4FF"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="3">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"><color rgb="FFE2E8F0"/></left><right style="thin"><color rgb="FFE2E8F0"/></right><top style="thin"><color rgb="FFE2E8F0"/></top><bottom style="thin"><color rgb="FFE2E8F0"/></bottom><diagonal/></border>'
            .'<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FF94A3B8"/></top><bottom style="double"><color rgb="FF94A3B8"/></bottom><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="8">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="4" fillId="4" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="5" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="3" fillId="5" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    private static function sanitizeCell(string $value): string
    {
        $normalized = trim(str_replace(["\r\n", "\r"], "\n", $value));
        if ($normalized === '' || $normalized === '-') {
            return $normalized;
        }

        // Prevent spreadsheet formula injection while keeping valid negative numbers intact.
        $first = $normalized[0];
        if (in_array($first, ['=', '+', '@'], true)) {
            return "'".$normalized;
        }
        if ($first === '-' && ! preg_match('/^-\d+(\.\d+)?$/', $normalized)) {
            return "'".$normalized;
        }

        return $normalized;
    }
}
