<?php

namespace App\Modules\Reports\Services;

use DomainException;
use XMLWriter;
use ZipArchive;

final class ExcelReport
{
    public function render(array $columns, iterable $rows, array $widths = []): string
    {
        if (! class_exists(ZipArchive::class) || ! class_exists(XMLWriter::class)) {
            throw new DomainException('Excel export requires PHP Zip and XMLWriter.');
        }
        $path = tempnam(WRITEPATH, 'hrm-report-');
        if ($path === false) {
            throw new DomainException('The Excel file could not be prepared.');
        }
        $sheet = null;
        try {
            $sheet = tempnam(WRITEPATH, 'hrm-sheet-');
            if ($sheet === false) {
                throw new DomainException('The Excel worksheet could not be prepared.');
            }
            $this->sheet($sheet, $columns, $rows, $widths);
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new DomainException('The Excel file could not be prepared.');
            }
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '</Types>');
            $zip->addFromString('_rels/.rels', $this->relation('officeDocument', 'xl/workbook.xml'));
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->relation('worksheet', 'worksheets/sheet1.xml'));
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
                . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $added = $zip->addFile($sheet, 'xl/worksheets/sheet1.xml');
            if (! $zip->close() || ! $added || ($contents = file_get_contents($path)) === false) {
                throw new DomainException('The Excel file could not be saved.');
            }
            return $contents;
        } finally {
            if (is_string($sheet)) {
                unlink($sheet);
            }
            unlink($path);
        }
    }

    private function relation(string $type, string $target): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/' . $type
            . '" Target="' . $target . '"/></Relationships>';
    }

    private function sheet(string $path, array $columns, iterable $rows, array $widths): void
    {
        $xml = new XMLWriter();
        if (! $xml->openUri($path)) {
            throw new DomainException('The Excel worksheet could not be opened.');
        }
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNs(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        if ($widths !== []) {
            $xml->startElement('cols');
            foreach ($widths as $index => $width) {
                $xml->startElement('col');
                $xml->writeAttribute('min', (string) ($index + 1));
                $xml->writeAttribute('max', (string) ($index + 1));
                $xml->writeAttribute('width', (string) $width);
                $xml->writeAttribute('customWidth', '1');
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->startElement('sheetData');
        $line = 0;
        $data = static function () use ($columns, $rows): iterable {
            yield $columns;
            yield from $rows;
        };
        foreach ($data() as $row) {
            if (++$line > 1048576) {
                throw new DomainException('The Excel row limit was reached. Select a smaller date range or one branch.');
            }
            $xml->startElement('row');
            $xml->writeAttribute('r', (string) $line);
            foreach (array_values($row) as $col => $cell) {
                $xml->startElement('c');
                $xml->writeAttribute('r', chr(65 + $col) . $line);
                if (is_int($cell)) {
                    $xml->writeElement('v', (string) $cell);
                    $xml->endElement();
                    continue;
                }
                // Inline strings avoid evaluating user-entered text as spreadsheet formulae.
                $xml->writeAttribute('t', 'inlineStr');
                $xml->startElement('is');
                $xml->writeElement('t', preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $cell) ?? '');
                $xml->endElement();
                $xml->endElement();
            }
            $xml->endElement();
            if ($line % 500 === 0) {
                $xml->flush();
            }
        }
        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();
        $xml->flush();
    }
}
