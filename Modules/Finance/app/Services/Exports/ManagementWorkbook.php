<?php

namespace Modules\Finance\Services\Exports;

use RuntimeException;
use XMLWriter;
use ZipArchive;

final class ManagementWorkbook
{
    public static function available(): bool
    {
        return class_exists(ZipArchive::class) && class_exists(XMLWriter::class);
    }

    /** @param iterable<list<string>> $rows */
    public function build(iterable $rows, string $sheetName = 'Balance sheet'): string
    {
        if (! self::available()) {
            throw new RuntimeException('Native workbook support is unavailable.');
        }

        $sheetName = match ($sheetName) {
            'Balance sheet', 'Income statement', 'Posted cash movements' => $sheetName,
            default => throw new RuntimeException('Unsupported workbook sheet.'),
        };
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8', 'yes');
        $writer->startElementNs(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $writer->startElement('sheetData');
        $rowNumber = 0;
        $bytes = 0;
        foreach ($rows as $row) {
            $rowNumber++;
            if ($rowNumber > 25000 || count($row) > 26) {
                throw new RuntimeException('Workbook exceeds the supported export size.');
            }
            $writer->startElement('row');
            $writer->writeAttribute('r', (string) $rowNumber);
            foreach ($row as $column => $text) {
                $bytes += strlen($text);
                if ($bytes > 8000000 || mb_strlen($text) > 32767 || preg_match('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', $text) !== 0) {
                    throw new RuntimeException('Workbook contains unsupported cell text or exceeds the supported export size.');
                }
                // Escape SpreadsheetML's reserved literal escape marker, not the spreadsheet text.
                $literal = preg_replace('/_x([0-9a-fA-F]{4})_/i', '_x005F_x$1_', $text);
                if ($literal === null) {
                    throw new RuntimeException('Invalid workbook cell text.');
                }
                $writer->startElement('c');
                $writer->writeAttribute('r', chr(65 + $column).$rowNumber);
                $writer->writeAttribute('t', 'inlineStr');
                $writer->startElement('is');
                $writer->startElement('t');
                $writer->writeAttributeNs('xml', 'space', 'http://www.w3.org/XML/1998/namespace', 'preserve');
                $writer->text($literal);
                $writer->endElement();
                $writer->endElement();
                $writer->endElement();
            }
            $writer->endElement();
        }
        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();
        $sheet = $writer->outputMemory();

        $path = tempnam(sys_get_temp_dir(), 'workspace-xlsx-');
        if ($path === false) {
            throw new RuntimeException('Could not prepare workbook.');
        }
        $zip = new ZipArchive;
        $opened = false;
        try {
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not prepare workbook.');
            }
            $opened = true;
            $parts = [
                '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
                '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.$sheetName.'" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
                'xl/worksheets/sheet1.xml' => $sheet,
            ];
            foreach ($parts as $name => $data) {
                if (! $zip->addFromString($name, $data)) {
                    throw new RuntimeException('Could not write workbook.');
                }
            }
            $closed = $zip->close();
            $opened = false;
            if (! $closed) {
                throw new RuntimeException('Could not finalize workbook.');
            }

            return $path;
        } catch (\Throwable $e) {
            if ($opened) {
                try {
                    @$zip->close();
                } catch (\Throwable) {
                    // The failed archive must not replace the original error.
                }
            }
            @unlink($path);
            throw $e;
        }
    }
}
