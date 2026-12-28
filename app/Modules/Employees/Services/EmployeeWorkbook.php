<?php

namespace App\Modules\Employees\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use SimpleXMLElement;
use ZipArchive;

final class EmployeeWorkbook
{
    private const XML_LIMIT = 2_000_000;
    private const SHEET_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    public function rows(string $file): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new DomainException('Enable PHP Zip to import Excel workbooks.');
        }
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            throw new DomainException('Choose a valid .xlsx workbook.');
        }
        try {
            $workbook = $this->xml($zip, 'xl/workbook.xml');
            $sheet = $workbook->children(self::SHEET_NS)->sheets->sheet[0];
            $relationshipId = (string) $sheet?->attributes(self::REL_NS)?->id;
            $sheetPath = $this->sheetPath($zip, $relationshipId);
            $date1904 = in_array((string) $workbook->children(self::SHEET_NS)->workbookPr->attributes()?->date1904, ['1', 'true'], true);
            $strings = [];
            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                foreach ($this->xml($zip, 'xl/sharedStrings.xml')->children(self::SHEET_NS)->si as $item) {
                    $strings[] = $this->cellText($item);
                }
            }
            return $this->worksheet($this->xml($zip, $sheetPath), $strings, $date1904);
        } finally {
            $zip->close();
        }
    }

    private function sheetPath(ZipArchive $zip, string $id): string
    {
        foreach ($this->xml($zip, 'xl/_rels/workbook.xml.rels')->children() as $link) {
            $target = (string) $link['Target'];
            if ($id !== '' && (string) $link['Id'] === $id && (string) $link['TargetMode'] !== 'External'
                && (string) $link['Type'] === self::REL_NS . '/worksheet'
                && preg_match('~^(?:/xl/)?worksheets/[A-Za-z0-9_-]+\.xml$~D', $target) === 1) {
                return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;
            }
        }
        throw new DomainException('Use a workbook with the employee template on its first worksheet.');
    }

    private function worksheet(SimpleXMLElement $sheet, array $strings, bool $date1904): array
    {
        $rows = [];
        $previous = 0;
        foreach ($sheet->children(self::SHEET_NS)->sheetData->row as $row) {
            $number = (int) $row->attributes()->r;
            if ($number > 10000 || $number <= $previous) {
                throw new DomainException('Use sequential rows starting at row 1 in the employee template.');
            }
            $previous = $number;
            $values = array_fill_keys(['A', 'B', 'C', 'D', 'E'], '');
            $seen = [];
            foreach ($row->c as $cell) {
                if ($cell->f->count() > 0) {
                    throw new DomainException("Replace formulas with values on row $number.");
                }
                $reference = (string) $cell->attributes()->r;
                if (! preg_match('/^([A-Z]{1,3})([1-9][0-9]*)$/D', $reference, $ref) || (int) $ref[2] !== $number) {
                    throw new DomainException("Check the cell references on row $number.");
                }
                $type = (string) $cell->attributes()->t;
                $value = (string) $cell->v;
                if ($type === 's') {
                    if (! ctype_digit($value) || ! isset($strings[(int) $value])) {
                        throw new DomainException("Check the text on row $number.");
                    }
                    $value = $strings[(int) $value];
                } elseif ($type === 'inlineStr') {
                    $value = $this->cellText($cell->is);
                } elseif ($value !== '' && ! in_array($type, ['', 'n', 'str', 'd'], true)) {
                    throw new DomainException("Enter text, a date, or a number on row $number.");
                }
                if (! array_key_exists($ref[1], $values)) {
                    if (trim($value) !== '') {
                        throw new DomainException("Remove extra columns on row $number.");
                    }
                    continue;
                }
                if (isset($seen[$ref[1]])) {
                    throw new DomainException("Check duplicate cells on row $number.");
                }
                $seen[$ref[1]] = true;
                $values[$ref[1]] = $ref[1] === 'E' && $number > 1
                    ? $this->date($value, $type, $date1904, $number) : trim($value);
            }

            if ($number === 1) {
                if (array_values($values) !== EmployeeImport::HEADERS) {
                    throw new DomainException('Keep the five headings from the employee import template.');
                }
                $rows[1] = $values;
            } elseif (implode('', $values) !== '') {
                if (! isset($rows[1]) || count($rows) >= EmployeeImport::MAX_ROWS + 1) {
                    throw new DomainException('Keep the template headings and import up to 250 employees at a time.');
                }
                $rows[$number] = array_combine(EmployeeImport::HEADERS, array_values($values));
            }
        }
        unset($rows[1]);
        return $rows;
    }

    private function date(string $value, string $type, bool $date1904, int $row): string
    {
        if ($value === '' || ! in_array($type, ['', 'n'], true)) {
            return trim($value);
        }
        if (! ctype_digit($value) || (int) $value > 2_900_000 || (! $date1904 && (int) $value < 61)) {
            throw new DomainException("Enter a valid start date on row $row.");
        }
        $base = new DateTimeImmutable($date1904 ? '1904-01-01' : '1899-12-30', new DateTimeZone('UTC'));
        return $base->modify('+' . (int) $value . ' days')->format('Y-m-d');
    }

    private function cellText(SimpleXMLElement $item): string
    {
        $text = (string) $item->t;
        foreach ($item->r as $segment) {
            $text .= (string) $segment->t;
        }
        return $text;
    }

    private function xml(ZipArchive $zip, string $name): SimpleXMLElement
    {
        // Parse only the expected pieces in memory, with a decompressed size cap and no entity definitions.
        $entry = $zip->statName($name);
        $source = $entry !== false && $entry['size'] <= self::XML_LIMIT ? $zip->getFromName($name, self::XML_LIMIT) : false;
        if ($source === false || str_contains($source, "\0") || preg_match('/<!\s*(?:DOCTYPE|ENTITY)/i', $source) === 1) {
            throw new DomainException('The workbook contains unsupported or oversized worksheet data.');
        }

        $xml = simplexml_load_string($source, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($xml === false) {
            throw new DomainException('The workbook contains invalid worksheet data.');
        }
        return $xml;
    }
}
