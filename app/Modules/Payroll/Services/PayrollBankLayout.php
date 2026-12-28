<?php

namespace App\Modules\Payroll\Services;

use DomainException;
use JsonException;

final class PayrollBankLayout
{
    private const FIELDS = [
        'account_number', 'ifsc', 'routing_code', 'beneficiary', 'bank_name', 'employee_number', 'amount', 'amount_minor',
        'payment_date', 'period', 'currency', 'transaction_reference', 'debit_account', 'constant',
    ];
    private const DELIMITERS = ['comma' => ',', 'pipe' => '|', 'tab' => "\t", 'semicolon' => ';'];
    private const CONTROL_FIELDS = ['row_count', 'total', 'total_minor', 'period', 'run_id', 'currency', 'debit_account', 'payment_date', 'constant'];

    public function validate(string $raw): array
    {
        try {
            $data = json_decode($raw, true, 12, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DomainException('Enter a valid bank layout in JSON.');
        }
        if (! is_array($data) || strlen($raw) > 12000 || ! is_array($data['columns'] ?? null)
            || ! array_is_list($data['columns']) || count($data['columns']) > 35
            || ! in_array($data['delimiter'] ?? null, [...array_keys(self::DELIMITERS), 'fixed'], true)
            || ! in_array($data['line_ending'] ?? null, ['LF', 'CRLF'], true)
            || ! in_array($data['encoding'] ?? null, ['UTF-8', 'ASCII', 'UTF-8-BOM'], true)
            || ! in_array($data['quoting'] ?? null, ['csv', 'none'], true)
            || ! is_bool($data['header'] ?? null)
            || ! in_array($data['date_format'] ?? '', ['Y-m-d', 'dmY', 'd/m/Y', 'd-m-Y', 'Ymd'], true)) {
            throw new DomainException('Check the bank file delimiter, columns, encoding, date format, headers and quoting.');
        }
        $name = $data['filename'] ?? '';
        if (! is_string($name) || strlen($name) > 80 || ! preg_match('/\A[A-Za-z0-9_.-]+\.(?:csv|txt|dat)\z/i',
            str_replace(['{period}', '{run}', '{version}', '{payment_date}'], '1', $name))) {
            throw new DomainException('Enter a safe bank filename ending in .csv, .txt or .dat.');
        }
        $fixed = $data['delimiter'] === 'fixed';
        if ($fixed && ($data['encoding'] !== 'ASCII' || $data['quoting'] !== 'none')) {
            throw new DomainException('Fixed-width layouts require ASCII and no CSV quoting.');
        }
        $columns = $this->columns($data['columns'], self::FIELDS, $fixed, $data['header']);
        $fields = array_column($columns, 'field');
        if (! in_array('account_number', $fields, true) || count(array_intersect(['amount', 'amount_minor'], $fields)) !== 1) {
            throw new DomainException('Include the beneficiary account and one payment amount column.');
        }
        $controls = [];
        foreach (['prefix', 'trailer'] as $edge) {
            if (! isset($data[$edge])) {
                continue;
            }
            if (! is_array($data[$edge]) || ! array_is_list($data[$edge]) || $data[$edge] === [] || count($data[$edge]) > 35) {
                throw new DomainException('A bank control record must contain a list of columns.');
            }
            $controls[$edge] = $this->columns($data[$edge], self::CONTROL_FIELDS, $fixed, false);
        }
        $data = array_intersect_key($data, array_flip(['delimiter', 'line_ending', 'encoding', 'quoting', 'header', 'date_format', 'filename']))
            + ['columns' => $columns] + $controls;
        if ($data['header']) {
            $this->row($data, array_column($columns, 'label'));
        }
        return $data;
    }

    private function columns(array $fields, array $allowed, bool $fixed, bool $header): array
    {
        $columns = [];
        foreach ($fields as $column) {
            $field = $column['field'] ?? null;
            if (! is_array($column) || ! in_array($field, $allowed, true)) {
                throw new DomainException('The bank layout contains an unsupported column.');
            }
            $label = $column['label'] ?? '';
            $value = $column['value'] ?? '';
            if (! is_string($label) || ! is_string($value) || strlen($label) > 100 || strlen($value) > 150 || ($header && $label === '')) {
                throw new DomainException('Check bank column labels and constant values.');
            }
            $item = ['field' => $field, 'label' => $label, 'value' => $value];
            if ($fixed) {
                $width = $column['width'] ?? null;
                $align = $column['align'] ?? 'left';
                $pad = $column['pad'] ?? ' ';
                if (! is_int($width) || $width < 1 || $width > 200 || ! in_array($align, ['left', 'right'], true) || ! in_array($pad, [' ', '0'], true)) {
                    throw new DomainException('Fixed-width columns need a byte width, alignment and padding character.');
                }
                $item += ['width' => $width, 'align' => $align, 'pad' => $pad];
            }
            $columns[] = $item;
        }
        return $columns;
    }

    public function row(array $layout, array $values, ?array $columns = null): string
    {
        $delimiter = self::DELIMITERS[$layout['delimiter']] ?? '';
        $lineEnding = $layout['line_ending'] === 'CRLF' ? "\r\n" : "\n";
        foreach ($values as $index => $value) {
            if (preg_match('/[\x00-\x1f\x7f]|\A\s*[=+\-@]/u', $value)
                || ($layout['encoding'] === 'ASCII' && preg_match('/[^\x20-\x7e]/', $value))
                || ($delimiter !== '' && $layout['quoting'] === 'none' && (str_contains($value, $delimiter) || str_contains($value, '"')))) {
                throw new DomainException('A bank field contains characters that the approved layout cannot represent.');
            }
            if ($layout['delimiter'] === 'fixed') {
                $field = ($columns ?? $layout['columns'])[$index];
                if (strlen($value) > $field['width']) {
                    throw new DomainException('A bank field exceeds the approved fixed width.');
                }
                $values[$index] = str_pad($value, $field['width'], $field['pad'], $field['align'] === 'left' ? STR_PAD_RIGHT : STR_PAD_LEFT);
            }
        }
        if ($layout['quoting'] === 'none') {
            return implode($delimiter, $values) . $lineEnding;
        }
        $stream = fopen('php://memory', 'w+');
        fputcsv($stream, $values, $delimiter, '"', '', $lineEnding);
        rewind($stream);
        $line = stream_get_contents($stream);
        fclose($stream);
        return $line;
    }

    public function mappedRow(array $layout, array $columns, array $values): string
    {
        return $this->row($layout, array_map(static fn (array $column): string => $column['field'] === 'constant'
            ? $column['value'] : $values[$column['field']], $columns), $columns);
    }
}
