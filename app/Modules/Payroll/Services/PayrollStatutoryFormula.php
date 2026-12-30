<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use DomainException;
use JsonException;

final class PayrollStatutoryFormula
{
    private const ROUNDING = ['paise', 'rupee_half_up', 'rupee_up'];

    public function validate(string $scheme, string $raw, array $policy): ?string
    {
        if ($raw === '') {
            return null;
        }
        try {
            $config = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DomainException('Enter valid calculation settings in JSON.');
        }
        if (! is_array($config) || strlen($raw) > 16000 || $policy['coverage'] !== 'configured'
            || ! in_array($config['rounding'] ?? null, self::ROUNDING, true)) {
            throw new DomainException('Calculated policies require applicable terms and a supported rounding choice.');
        }
        $formula = ['version' => 1, 'rounding' => $config['rounding']];
        if (in_array($scheme, ['pf', 'esi'], true)) {
            if ($policy['employee_rate_units'] === null || $policy['employer_rate_units'] === null
                || ! in_array($config['basis'] ?? null, ['gross', 'verified_wage'], true)) {
                throw new DomainException('Enter both contribution rates and select gross or verified wages.');
            }
            if ($scheme === 'esi' && $policy['wage_limit_minor'] !== null) {
                throw new DomainException('Record the ESI eligibility limit in the reviewed terms. It does not cap contribution wages.');
            }
            $formula += [
                'basis' => $config['basis'], 'employeeRate' => $policy['employee_rate_units'],
                'employerRate' => $policy['employer_rate_units'], 'cap' => $policy['wage_limit_minor'],
            ];
            if ($scheme === 'esi' && isset($config['employee_exempt_at_or_below'])) {
                $formula['employeeExemptThrough'] = $this->minor($config['employee_exempt_at_or_below']);
            }
        } elseif ($scheme === 'pt') {
            $basis = $config['basis'] ?? null;
            if (! in_array($basis, ['gross', 'verified_wage'], true)) {
                throw new DomainException('Select a professional tax wage basis.');
            }
            $formula += ['basis' => $basis, 'bands' => $this->bands($config['bands'] ?? null, false)];
            if (isset($config['automatic']) || isset($config['women_bands'])) {
                if (($config['automatic'] ?? null) !== true || $basis !== 'gross') {
                    throw new DomainException('Automatic PT requires monthly payroll gross.');
                }
                $formula['automatic'] = true;
                if (isset($config['women_bands'])) {
                    $formula['womenBands'] = $this->bands($config['women_bands'], false);
                }
            }
        } else {
            $year = $config['tax_year'] ?? null;
            if (! is_int($year) || $year < 2000 || $year > 9998) {
                throw new DomainException('Enter the starting year of the approved tax period.');
            }
            $formula['year'] = $year;
            if (($policy['jurisdiction'] ?? '') === 'Bangladesh') {
                $start = $config['tax_year_start_month'] ?? null;
                if (! is_int($start) || $start < 1 || $start > 12) {
                    throw new DomainException('Enter the approved tax year start month from 1 to 12.');
                }
                $formula['startMonth'] = $start;
            }
            if (isset($config['regimes'])) {
                $regimes = $config['regimes'];
                if (! is_array($regimes) || $regimes === [] || count($regimes) > 8) {
                    throw new DomainException('Supply the approved TDS regimes and their rule settings.');
                }
                foreach ($regimes as $code => $terms) {
                    if (! is_string($code) || ! preg_match('/\A[a-z][a-z0-9_-]{0,19}\z/', $code) || ! is_array($terms)) {
                        throw new DomainException('Use short names for the approved TDS regimes.');
                    }
                    $formula['regimes'][$code] = $this->taxTerms($terms);
                }
            } else {
                $formula += $this->taxTerms($config);
            }
        }
        $examples = $config['examples'] ?? null;
        $ptGroups = [];
        if (! is_array($examples) || ! array_is_list($examples) || $examples === [] || count($examples) > 20) {
            throw new DomainException('Enter at least one independently checked example for the policy reviewer.');
        }
        $checkedRegimes = [];
        foreach ($examples as $example) {
            if (! is_array($example) || ! is_array($example['inputs'] ?? null)) {
                throw new DomainException('Each example needs inputs and expected employee and employer amounts.');
            }
            $gross = $this->minor($example['inputs']['gross'] ?? '0');
            $month = $example['month'] ?? '';
            if (! is_string($month) || ! preg_match('/\A[2-9]\d{3}-(?:0[1-9]|1[0-2])\z/', $month)) {
                throw new DomainException('Each calculation example needs a payroll month in YYYY-MM format.');
            }
            $calculated = $this->calculate($scheme, $formula, $example['inputs'], $gross, $month . '-01');
            if (isset($formula['automatic'])) {
                if (! isset($example['inputs']['gross'])) {
                    throw new DomainException('Enter gross pay for the checked PT example.');
                }
                if (isset($formula['womenBands'])) {
                    $ptGroups[$example['inputs']['pt_group']] = true;
                }
            }
            if ($calculated['employee'] !== $this->minor($example['employee'] ?? null)
                || $calculated['employer'] !== $this->minor($example['employer'] ?? null)) {
                throw new DomainException('The formula does not match an expected result. Review the settings and examples.');
            }
            if (isset($calculated['regime'])) {
                $checkedRegimes[$calculated['regime']] = true;
            }
        }
        if (isset($formula['womenBands']) && count($ptGroups) !== 2) {
            throw new DomainException('Supply a checked PT example for each schedule.');
        }
        if (array_diff_key($formula['regimes'] ?? [], $checkedRegimes) !== []) {
            throw new DomainException('Supply a checked example for each TDS regime.');
        }
        return json_encode(['formula' => $formula, 'examples' => $examples], JSON_THROW_ON_ERROR);
    }

    public function calculate(string $scheme, array $rule, array $input, int $gross, string $month): array
    {
        if ($scheme === 'tds') {
            return $this->withholding($rule, $input);
        }
        $wage = $rule['basis'] === 'gross' ? $gross : $this->minor($input['wage'] ?? null);
        if ($wage < 0 || $wage > 99999999999) {
            throw new DomainException('The wage is outside the supported calculation range.');
        }
        if ($scheme === 'pt') {
            if (! preg_match('/\A\d{4}-(0[1-9]|1[0-2])(?:-01)?\z/', $month)) {
                throw new DomainException('Select a valid payroll month for PT.');
            }
            $bands = $rule['bands'];
            if (isset($rule['womenBands'])) {
                $bands = match ($input['pt_group'] ?? null) {
                    'men' => $bands,
                    'women' => $rule['womenBands'],
                    default => throw new DomainException('Review the employee PT category before calculating payroll.'),
                };
            }
            foreach ($bands as $band) {
                if ($band['to'] === null || $wage <= $band['to']) {
                    $amount = $band['months'][(int) substr($month, 5, 2)] ?? $band['charge'];
                    return ['employee' => $this->round($amount, 1, $rule['rounding']), 'employer' => 0, 'wage' => $wage];
                }
            }
        }
        $basis = $rule['cap'] === null ? $wage : min($wage, $rule['cap']);
        $daily = isset($rule['employeeExemptThrough']) ? $this->minor($input['daily_wage'] ?? null) : null;
        $employeeRate = $daily !== null && $daily <= $rule['employeeExemptThrough'] ? 0 : $rule['employeeRate'];
        $result = [
            'employee' => $this->round($basis * $employeeRate, 1000000, $rule['rounding']),
            'employer' => $this->round($basis * $rule['employerRate'], 1000000, $rule['rounding']),
            'wage' => $wage, 'contributionBasis' => $basis,
        ];
        if ($daily !== null) {
            $result['dailyWage'] = $daily;
        }
        return $result;
    }

    private function withholding(array $rule, array $input): array
    {
        $regime = null;
        if (isset($rule['regimes'])) {
            $regime = $input['regime'] ?? null;
            if (! is_string($regime) || ! isset($rule['regimes'][$regime])) {
                throw new DomainException('Choose the employee’s approved TDS regime.');
            }
            $rule += $rule['regimes'][$regime];
        }
        $income = $this->minor($input['taxable_income'] ?? null);
        $prior = $this->minor($input['prior_withholding'] ?? null);
        $date = $input['payment_date'] ?? null;
        $periods = filter_var($input['remaining_payments'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);
        $year = $rule['year'];
        $start = $rule['startMonth'] ?? 4;
        if (! is_string($date) || ! AttendanceDates::validDate($date)
            || $date < sprintf('%04d-%02d-01', $year, $start) || $date >= sprintf('%04d-%02d-01', $year + 1, $start)
            || $periods === false || $income > $rule['supportedThrough']) {
            throw new DomainException('TDS requires the policy tax year, projected taxable income within its supported range and remaining payments.');
        }
        $month = (int) substr($date, 5, 2);
        $monthsLeft = 12 - (($month - $start + 12) % 12);
        if ($periods > $monthsLeft) {
            throw new DomainException('Remaining payments exceed the months left in the selected tax year.');
        }
        $from = 0;
        $taxNumerator = 0;
        foreach ($rule['bands'] as $band) {
            $to = min($income, $band['to'] ?? $income);
            $taxNumerator += max(0, $to - $from) * $band['rate'];
            if ($to === $income) {
                break;
            }
            $from = $to;
        }
        $tax = $this->round($taxNumerator, 1000000, 'paise');
        if ($income <= $rule['rebateThrough']) {
            $tax = max(0, $tax - $rule['rebateLimit']);
        } elseif ($rule['rebateMarginalRelief']) {
            $tax = min($tax, $income - $rule['rebateThrough']);
        }
        $annual = $this->round($tax * (1000000 + $rule['cessRate']), 1000000, $rule['annualRounding'] ?? 'paise');
        $result = [
            'employee' => $this->round(max(0, $annual - $prior), $periods, $rule['rounding']), 'employer' => 0,
            'projectedTaxable' => $income, 'priorWithholding' => $prior, 'annualTax' => $annual,
            'paymentDate' => $date, 'remainingPayments' => $periods,
        ];
        return $regime === null ? $result : $result + ['regime' => $regime];
    }

    private function taxTerms(array $config): array
    {
        $terms = [
            'bands' => $this->bands($config['bands'] ?? null, true),
            'supportedThrough' => $this->minor($config['supported_through'] ?? null),
            'rebateThrough' => $this->minor($config['rebate_through'] ?? '0'),
            'rebateLimit' => $this->minor($config['rebate_limit'] ?? '0'),
            'rebateMarginalRelief' => ($config['rebate_marginal_relief'] ?? false) === true,
            'cessRate' => $this->rate($config['cess_percent'] ?? null),
            'annualRounding' => $config['annual_rounding'] ?? 'paise',
        ];
        if ($terms['supportedThrough'] === 0 || $terms['rebateThrough'] > $terms['supportedThrough']
            || ! in_array($terms['annualRounding'], self::ROUNDING, true)
            || ($terms['rebateMarginalRelief'] && ($terms['rebateThrough'] === 0 || $terms['rebateLimit'] === 0))) {
            throw new DomainException('Check the supported TDS range, rounding and rebate settings.');
        }
        return $terms;
    }

    private function bands(mixed $input, bool $tax): array
    {
        if (! is_array($input) || ! array_is_list($input) || $input === [] || count($input) > 32) {
            throw new DomainException('Enter an ordered list of bands ending with an unlimited band.');
        }
        $result = [];
        $previous = -1;
        foreach ($input as $index => $band) {
            if (! is_array($band) || ! array_key_exists('to', $band)) {
                throw new DomainException('Enter a limit for each band, using null for the last band.');
            }
            $ceiling = $band['to'] === null ? null : $this->minor($band['to']);
            if (($ceiling === null) !== ($index === count($input) - 1) || ($ceiling !== null && $ceiling <= $previous)) {
                throw new DomainException('Band limits must increase and the final limit must be null.');
            }
            $previous = $ceiling;
            if ($tax) {
                $result[] = ['to' => $ceiling, 'rate' => $this->rate($band['percent'] ?? null)];
                continue;
            }
            $months = [];
            if (! is_array($band['months'] ?? [])) {
                throw new DomainException('Enter professional tax overrides by calendar month.');
            }
            foreach ($band['months'] ?? [] as $number => $amount) {
                if (! preg_match('/\A(?:[1-9]|1[0-2])\z/', (string) $number)) {
                    throw new DomainException('Use calendar months 1 through 12 for professional tax overrides.');
                }
                $months[(int) $number] = $this->minor($amount);
            }
            $result[] = ['to' => $ceiling, 'charge' => $this->minor($band['charge'] ?? null), 'months' => $months];
        }
        return $result;
    }

    private function minor(mixed $value): int
    {
        if (! is_string($value) || ! preg_match('/\A(\d{1,9})(?:\.(\d{1,2}))?\z/', trim($value), $parts)) {
            throw new DomainException('Enter amounts as nonnegative decimal strings with up to two decimal places.');
        }
        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    private function rate(mixed $value): int
    {
        if (! is_string($value) || ! preg_match('/\A(\d{1,3})(?:\.(\d{1,4}))?\z/', $value, $parts)) {
            throw new DomainException('Enter percentage strings with up to four decimal places.');
        }
        $scaled = (int) $parts[1] * 10000 + (int) str_pad($parts[2] ?? '', 4, '0');
        if ($scaled > 1000000) {
            throw new DomainException('Percentages cannot exceed 100.');
        }
        return $scaled;
    }

    private function round(int $numerator, int $denominator, string $mode): int
    {
        $unit = $mode === 'paise' ? 1 : 100;
        $divisor = $denominator * $unit;
        $bias = $mode === 'rupee_up' ? $divisor - 1 : intdiv($divisor, 2);
        return intdiv($numerator + $bias, $divisor) * $unit;
    }
}
