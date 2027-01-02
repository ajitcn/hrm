<?php

namespace App\Modules\Employees\Services;

use App\Modules\Organizations\Services\EmploymentTypes;
use App\Modules\Reports\Services\ExcelReport;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use SimpleXMLElement;
use ZipArchive;

final class EmployeeWorkbook
{
    public const MANAGER_HEADERS = ['Employee Number', 'Assigned To Employee Number'];
    public const DIRECTORY_HEADERS = [
        'Employee Id', 'First Name', 'Middle Name', 'Last Name', 'Full Name', 'Work Email',
        'Start Date', 'Month Of Start', 'Continuous Service Date', 'Length Of Service',
        'Job Role', 'Company', 'Location', 'Reports To', 'Employment Type',
    ];
    private const XML_LIMIT = 2_000_000;
    private const SHEET_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    public function sample(array $organization, array $branches): string
    {
        // Use fictional employees and only the importing user's visible locations.
        $type = EmploymentTypes::options($organization)[0] ?? '';
        $first = $branches[0]['name'] ?? 'Enter branch name';
        $rows = [
            ['SAMPLE 001', 'Asha', '', 'Example', 'Asha Example', 'asha@example.test', '12/Aug/2025',
                'Aug 2025', '', '', '', $organization['name'], $first, '', $type],
            ['SAMPLE 002', 'Ravi', 'K', 'Example', 'Ravi K Example', 'ravi@example.test', '03/Sep/2025',
                'Sep 2025', '', '', '', $organization['name'], $branches[1]['name'] ?? $first, 'Asha Example', $type],
        ];
        return (new ExcelReport())->render(self::DIRECTORY_HEADERS, $rows,
            [18, 16, 16, 16, 24, 32, 18, 19, 28, 22, 22, 36, 30, 24, 23]);
    }

    public function rows(string $file, bool $managers = false, bool $selection = false, ?array $template = null): array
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
            return $this->worksheet($this->xml($zip, $sheetPath), $strings, $date1904, $managers, $selection, $template);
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

    private function worksheet(SimpleXMLElement $sheet, array $strings, bool $date1904, bool $managers, bool $selection, ?array $template): array
    {
        $headers = $template ?? ($selection ? ['Employee Number'] : ($managers ? self::MANAGER_HEADERS : self::DIRECTORY_HEADERS));
        $rows = [];
        $previous = 0;
        $hasHeader = false;
        foreach ($sheet->children(self::SHEET_NS)->sheetData->row as $row) {
            $number = (int) $row->attributes()->r;
            if ($number > 10000 || $number <= $previous) {
                throw new DomainException('Use sequential rows starting at row 1 in the employee template.');
            }
            $previous = $number;
            $values = array_fill_keys(range('A', chr(64 + count($headers))), '');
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
                $values[$ref[1]] = $template === null && $ref[1] === 'G' && $number > 1
                    ? $this->date($value, $type, $date1904) : trim($value);
            }

            if ($number === 1) {
                if ($template !== null && array_values($values) !== $headers) {
                    throw new DomainException('Use the downloaded template and keep the column headings in order.');
                }
                if ($managers && array_map('strtolower', array_values($values)) !== array_map('strtolower', $headers)) {
                    throw new DomainException('Use Employee Number in A1 and Assigned To Employee Number in B1.');
                }
                if ($selection && array_values($values) !== $headers) {
                    throw new DomainException('Use Employee Number in A1 with one employee number per row.');
                }
                if (! $selection && ! $managers && array_values($values) !== $headers) {
                    throw new DomainException('Use the 15 employee directory headings in the order shown on the import page.');
                }
                $hasHeader = true;
            } elseif (implode('', $values) !== '') {
                if (! $hasHeader || count($rows) >= EmployeeImport::MAX_ROWS) {
                    throw new DomainException('Keep the template headings and import up to 250 employees at a time.');
                }
                $rows[$number] = array_combine($headers, array_values($values));
            }
        }
        return $rows;
    }

    private function date(string $value, string $type, bool $date1904): string
    {
        // Preserve invalid text for row-level feedback alongside the other errors.
        $value = trim($value);
        if (preg_match('~^\d{1,2}/[A-Za-z]{3}/\d{4}$~D', $value)) {
            $date = DateTimeImmutable::createFromFormat('!j/M/Y', $value, new DateTimeZone('UTC'));
            if (! $date || strcasecmp($date->format('j/M/Y'), ltrim($value, '0')) !== 0) {
                return $value;
            }
            return $date->format('Y-m-d');
        }
        if ($value === '' || ! in_array($type, ['', 'n'], true)) {
            return $value;
        }
        if (! ctype_digit($value) || (int) $value > 2_900_000 || (! $date1904 && (int) $value < 61)) {
            return $value;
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
