<?php

namespace App\Modules\Payroll\Services;

use DomainException;

final class ExitComponentCalculator
{
    public const METHOD = 'verified-units-times-unit-rate-v1';
    public const COMPONENTS = [
        'unpaid_wages' => 'Approved unpaid wage days',
        'leave' => 'Approved encashable days',
        'gratuity' => 'Approved gratuity units',
        'notice' => 'Approved notice shortfall days',
    ];

    public function calculate(mixed $input): array
    {
        if (! is_array($input) || array_diff_key($input, self::COMPONENTS) !== []) {
            throw new DomainException('Select valid exit settlement calculation components.');
        }

        $results = [];
        foreach (self::COMPONENTS as $component => $label) {
            $line = $input[$component] ?? [];
            if (! is_array($line)) {
                throw new DomainException("Check the approved units and rate for $label.");
            }
            $units = $line['units'] ?? '';
            $rate = $line['rate'] ?? '';
            if ($units === '' && $rate === '') {
                continue;
            }
            $quantity = $this->hundredths($units, 5, $label);
            $rateMinor = $this->hundredths($rate, 8, $label);
            $amount = intdiv($quantity * $rateMinor + 50, 100);
            if ($amount < 1 || $amount > 999_999_999_999) {
                throw new DomainException("The calculated amount for $label is outside the supported range.");
            }
            $results[$component] = [
                'units_hundredths' => $quantity, 'rate_minor' => $rateMinor, 'amount_minor' => $amount,
            ];
        }
        return $results;
    }

    private function hundredths(mixed $input, int $digits, string $label): int
    {
        if (! is_string($input) || ! preg_match('~\A(\d{1,' . $digits . '})(?:\.(\d{1,2}))?\z~', $input, $parts)) {
            throw new DomainException("Enter approved units and a rate with up to two decimal places for $label.");
        }
        $result = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($result <= 0) {
            throw new DomainException("Enter positive units and a positive rate for $label.");
        }
        return $result;
    }
}
