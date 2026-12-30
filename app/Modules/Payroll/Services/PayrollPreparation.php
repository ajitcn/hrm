<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Payroll\Models\PayrollPreparationModel;
use DateTimeImmutable;
use DateTimeZone;

final class PayrollPreparation
{
    public function __construct(private PayrollPreparationModel $inputs)
    {
    }

    public static function month(mixed $value, DateTimeZone $zone): ?DateTimeImmutable
    {
        if (! is_string($value) || ! preg_match('/\A[2-9]\d{3}-(?:0[1-9]|1[0-2])\z/', $value) || $value > '9999-11') {
            return null;
        }
        return new DateTimeImmutable($value . '-01', $zone);
    }

    public function employees(array $scope, ?int $branch, DateTimeImmutable $month, string $currency, array $include = []): array
    {
        $start = $month->format('Y-m-d');
        $nextMonth = $month->modify('+1 month');
        $next = $nextMonth->format('Y-m-d');
        $people = $this->inputs->people($scope, $branch);
        $salaries = $this->inputs->salaries($scope, $branch, $start);
        $draftSalaries = $this->inputs->onboardingSalaries($scope, $branch, $start);
        $lifecycle = $this->groupByEmployee($this->inputs->lifecycle($scope, $branch, $next));
        // Existing drafts span at most 120 calendar months. Use their stored amount for the selected installment.
        $drafts = $this->deductions($scope, $branch, $month);
        $nextMonthUtc = $nextMonth->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        $approvedPlans = $this->groupByEmployee($this->inputs->approvedDeductionPlans($scope, $branch, $start, $nextMonthUtc));
        $advances = $this->groupByEmployee($this->inputs->advances($scope, $branch, $start, $next));
        $rows = [];

        foreach ($people as $person) {
            $id = (int) $person['id'];
            $isDraft = $person['record_type'] === 'draft';
            $profile = json_decode($person['onboarding_profile'] ?? '', true);
            $joined = $profile['start_date'] ?? '';
            $joined = is_string($joined) && AttendanceDates::validDate($joined) ? $joined : null;
            $outside = $joined !== null && $joined >= $next;
            $events = [];
            $employeeDrafts = [];
            $employeeAdvances = [];

            if (! $isDraft) {
                [$previousExit, $events] = $this->employmentEvents($lifecycle[$id] ?? [], $start);
                $outside = $outside || ($previousExit && $events === []);
                $employeeDrafts = $drafts[$id] ?? [];
                $employeeAdvances = $advances[$id] ?? [];
            }
            if ($outside && ($isDraft || ! isset($include[$id])) && $events === [] && $employeeDrafts === [] && $employeeAdvances === []) {
                continue;
            }

            $salary = $isDraft ? ($draftSalaries[$id] ?? null) : ($salaries[$id] ?? null);
            $flags = $this->flags($person, $salary, $joined, $outside, $events, $currency, $isDraft);
            if ($this->hasCurrencyMismatch($employeeDrafts, $employeeAdvances, $currency)) {
                $flags[] = 'Other currency on draft or advance';
            }
            $employeePlans = $isDraft || $outside ? [] : ($approvedPlans[$id] ?? []);
            if (array_diff(array_column($employeePlans, 'currency'), [$currency]) !== []) {
                $flags[] = 'Approved deduction plan currency differs';
            }
            unset($person['onboarding_profile']);
            $rows[] = $person + [
                'ptGroup' => match ($profile['gender'] ?? '') {
                    'Male' => 'men',
                    'Female' => 'women',
                    default => null,
                },
                'salary' => $salary, 'flags' => $flags, 'isDraft' => $isDraft,
                'deductions' => $employeeDrafts, 'advances' => $employeeAdvances, 'joined' => $joined,
                'approvedPlans' => array_map(static fn (array $plan): array => [
                    'id' => (int) $plan['id'], 'firstMonth' => $plan['first_month'], 'finalMonth' => $plan['final_month'],
                    'amount' => (int) $plan['amount_minor'], 'currency' => $plan['currency'], 'approvedAt' => $plan['approved_at'],
                ], $employeePlans),
                'lifecycle' => $isDraft ? [] : ($lifecycle[$id] ?? []),
            ];
        }
        return $rows;
    }

    private function groupByEmployee(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[(int) $row['employee_id']][] = $row;
        }
        return $groups;
    }

    private function deductions(array $scope, ?int $branch, DateTimeImmutable $month): array
    {
        $start = $month->format('Y-m-d');
        $earliest = $month->modify('-119 months')->format('Y-m-d');
        $totals = [];
        foreach ($this->inputs->deductionDrafts($scope, $branch, $start, $earliest) as $draft) {
            $first = new DateTimeImmutable($draft['first_month'], $month->getTimezone());
            $age = $first->diff($month);
            if ($age->y * 12 + $age->m >= (int) $draft['months']) {
                continue;
            }
            $employee = (int) $draft['employee_id'];
            $currency = $draft['currency'];
            $totals[$employee][$currency] ??= ['currency' => $currency, 'amount_minor' => 0, 'record_count' => 0];
            $totals[$employee][$currency]['amount_minor'] += (int) $draft['amount_minor'];
            $totals[$employee][$currency]['record_count']++;
        }
        return $totals;
    }

    private function employmentEvents(array $events, string $start): array
    {
        $previousExit = false;
        $inside = [];
        foreach ($events as $event) {
            if ($event['effective_date'] < $start) {
                $previousExit = $event['kind'] === 'exited';
                continue;
            }
            $inside[] = ($event['kind'] === 'exited' ? 'Exit' : 'Rehire') . ' · ' . display_date($event['effective_date']);
        }
        return [$previousExit, $inside];
    }

    private function flags(
        array $person, ?array $salary, ?string $joined, bool $outside, array $events, string $currency, bool $isDraft,
    ): array {
        $flags = $events;
        if ($joined === null) {
            $flags[] = 'Joining date missing';
        }
        if ($outside) {
            $flags[] = 'Outside recorded employment';
        } elseif ($salary === null) {
            $flags[] = 'Salary missing';
        }
        if ($salary !== null && $salary['currency'] !== $currency) {
            $flags[] = 'Salary currency differs';
        }
        if ($isDraft) {
            return ['Account setup pending', ...$flags];
        }
        if (! (bool) $person['active']) {
            $flags[] = 'Account inactive';
        }
        if ($salary === null || $outside) {
            return $flags;
        }
        if ($salary['profile_id'] === null) {
            $flags[] = 'Salary structure missing for this version';
            return $flags;
        }
        $applicability = json_decode($salary['applicability'] ?? '', true) ?: [];
        foreach (EmployeePayrollProfiles::APPLICABILITY as $key => $label) {
            if (! in_array($applicability[$key] ?? null, ['yes', 'no'], true)) {
                $flags[] = 'Statutory settings need review';
                break;
            }
        }
        return $flags;
    }

    private function hasCurrencyMismatch(array $drafts, array $advances, string $currency): bool
    {
        $stored = [...array_column($drafts, 'currency'), ...array_column($advances, 'currency')];
        return array_diff($stored, [$currency]) !== [];
    }
}
