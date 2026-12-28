<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeDeductionPlanModel;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeScheduleModel;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Payroll\Models\EmployeeAdvanceModel;
use App\Modules\Payroll\Models\PayrollInputModel;
use DateTimeImmutable;
use DateTimeZone;

final class EmployeeHistoryPresenter
{
    private const CATEGORIES = [
        'employment' => ['label' => 'Employment', 'icon' => 'people'],
        'attendance' => ['label' => 'Work schedule', 'icon' => 'clock'],
        'offboarding' => ['label' => 'Offboarding & assets', 'icon' => 'file'],
        'payroll' => ['label' => 'Payroll', 'icon' => 'deduction'],
    ];

    public function prepare(
        array $employee, array $scope, DateTimeZone $zone, bool $canViewPayroll, ?string $recoveryCurrency = null,
        array $query = [],
    ): array
    {
        $records = new OrganizationReadModel();
        $branches = array_column($records->branches($scope), 'name', 'id');
        $catalog = array_column($records->catalog($scope), 'name', 'id');
        $managers = array_column((new EmployeeModel())->listForOrganization($scope), 'name', 'id');
        $events = [];
        foreach ((new EmployeeHistoryModel())->forEmployee($employee) as $row) {
            if (! $canViewPayroll && $row['kind'] === 'offboarding_settlement') {
                continue;
            }
            $details = json_decode($row['details'], true, flags: JSON_THROW_ON_ERROR);
            $reason = $details['reason'] ?? '';
            $items = $reason === '' ? [] : ['Reason · ' . $reason];
            $label = match ($row['kind']) {
                'assignment' => array_key_exists('designation_id', $details) && $details['designation_id']['from'] !== null
                    ? 'Designation changed' : 'Assignment recorded',
                'promotion' => 'Promotion recorded',
                'contracted_hours_changed' => 'Contracted hours changed',
                'probation_confirmed' => 'Probation confirmed',
                'probation_extended' => 'Probation extended',
                'offboarding_notice' => 'Resignation recorded',
                'offboarding_review' => 'Notice and clearance updated',
                'offboarding_withdraw' => 'Resignation withdrawn',
                'offboarding_settlement' => 'Settlement status updated',
                'asset_assigned' => 'Company asset assigned',
                'asset_returned' => 'Company asset returned',
                default => ucfirst($row['kind']),
            };
            if ($row['kind'] === 'assignment') {
                foreach ($details as $field => $change) {
                    $names = match ($field) {
                        'branch_id' => $branches,
                        'manager_id' => $managers,
                        default => $catalog,
                    };
                    $from = $this->assignmentName($names, $change['from']);
                    $to = $this->assignmentName($names, $change['to']);
                    $items[] = ucfirst(str_replace('_', ' ', substr($field, 0, -3))) . " · $from → $to";
                }
            } elseif ($row['kind'] === 'promotion') {
                array_unshift($items, 'Designation · ' . $details['from_designation'] . ' → ' . $details['to_designation']);
            } elseif ($row['kind'] === 'contracted_hours_changed') {
                $from = $details['from'] === '' ? 'Not recorded' : $details['from'] . ' hours/week';
                $to = $details['to'] === '' ? 'Not recorded' : $details['to'] . ' hours/week';
                $items[] = "$from → $to";
            } elseif (isset($details['asset'])) {
                array_unshift($items, $details['asset']);
            } elseif (isset($details['next_review_date'])) {
                $items[] = 'New review date · ' . $details['next_review_date'];
            }
            $category = match ($row['kind']) {
                'offboarding_settlement' => 'payroll',
                'offboarding_notice', 'offboarding_review', 'offboarding_withdraw', 'exited', 'asset_assigned', 'asset_returned' => 'offboarding',
                default => 'employment',
            };
            $events[] = $this->event($row['effective_date'], $label, $items, $row['created_at'], $category);
        }
        foreach ((new EmployeeScheduleModel())->historyForEmployee($scope + ['employee_id' => $employee['id']]) as $schedule) {
            $assignments = json_decode($schedule['assignments'], true, flags: JSON_THROW_ON_ERROR);
            $items = [];
            foreach (EmployeeOnboardingProfile::ASSIGNMENTS as $kind => $label) {
                $items[] = $label . ' · ' . ($assignments[$kind]['name'] ?? 'Unassigned');
            }
            $events[] = $this->event($schedule['effective_date'], 'Work schedule recorded', $items, category: 'attendance');
        }

        $advanceOptions = [];
        if ($canViewPayroll) {
            $events = array_merge($events, $this->salaryEvents($employee), $this->deductionEvents($employee, $scope, $zone));
            $approvedRecoveries = (new PayrollInputModel())->approvedRecoveryTotals($employee);
            foreach ((new EmployeeAdvanceModel())->forEmployee($employee) as $advance) {
                $id = (int) $advance['id'];
                $approved = $approvedRecoveries[$id] ?? 0;
                $remaining = (int) $advance['amount_minor'] - $approved;
                $recoveryUrl = null;
                $amount = $this->money((int) $advance['amount_minor'], $advance['currency']);
                $items = [$amount . ' · Reference ' . $advance['reference'], $advance['reason']];
                if ($advance['voided_at'] === null) {
                    if ($approved === 0) {
                        $advanceOptions[$id] = $advance['reference'] . ' · ' . $amount . ' · ' . $advance['paid_on'];
                    } else {
                        $items[] = 'Approved for recovery · ' . $this->money($approved, $advance['currency']);
                    }
                    if ($recoveryCurrency === $advance['currency'] && $remaining > 0) {
                        $items[] = 'Available to schedule · ' . $this->money($remaining, $advance['currency']);
                        $recoveryUrl = site_url("organization/{$scope['company_id']}/payroll/inputs") . '?'
                            . http_build_query(['employee_id' => $employee['id'], 'advance_id' => $id]) . '#new-payroll-input';
                    }
                } else {
                    $items[] = 'Record voided';
                    $events[] = $this->event($this->localDate($advance['voided_at'], $zone), 'Advance record voided',
                        ['Reference ' . $advance['reference'], $advance['void_reason']], $advance['voided_at'], 'payroll');
                }
                $events[] = $this->event($advance['paid_on'], 'Advance payment recorded', $items, $advance['created_at'], 'payroll')
                    + ['recoveryUrl' => $recoveryUrl];
            }
        }
        usort($events, static fn (array $a, array $b): int => [$b['effective_date'], $b['recordedAt']] <=> [$a['effective_date'], $a['recordedAt']]);
        $today = (new DateTimeImmutable('today', $zone))->format('Y-m-d');
        foreach ($events as &$event) {
            $event['scheduled'] = $event['effective_date'] > $today;
        }
        unset($event);

        return compact('events', 'advanceOptions', 'today') + [
            'timeline' => $this->timeline($events, $query, $canViewPayroll),
            'homeBranch' => $branches[$employee['branch_id']] ?? 'Unassigned',
            'designation' => $catalog[$employee['designation_id'] ?? 0] ?? 'Unassigned',
        ];
    }

    private function timeline(array $events, array $query, bool $canViewPayroll): array
    {
        $categories = self::CATEGORIES;
        if (! $canViewPayroll) {
            unset($categories['payroll']);
        }
        $category = $query['category'] ?? '';
        $category = is_string($category) && isset($categories[$category]) ? $category : '';
        $scheduledOnly = ($query['timing'] ?? '') === 'scheduled';
        $groups = [];
        $scheduledCount = 0;
        $shown = 0;
        foreach ($events as $event) {
            $scheduledCount += (int) $event['scheduled'];
            if (($category !== '' && $event['category'] !== $category) || ($scheduledOnly && ! $event['scheduled'])) {
                continue;
            }
            $date = new DateTimeImmutable($event['effective_date']);
            $groups[$date->format('F Y')][] = $event + [
                'dateLabel' => $date->format('d-m-Y'),
                'style' => $categories[$event['category']],
            ];
            ++$shown;
        }
        $activeFilterCount = (int) ($category !== '') + (int) $scheduledOnly;
        $total = count($events);

        return compact('groups', 'categories', 'category', 'scheduledOnly', 'activeFilterCount', 'total', 'shown', 'scheduledCount');
    }

    private function salaryEvents(array $employee): array
    {
        $events = [];
        $previous = null;
        foreach ((new EmployeeSalaryModel())->historyForEmployee($employee) as $salary) {
            $amount = $this->money((int) $salary['monthly_minor'], $salary['currency']);
            $label = match (true) {
                $previous === null => 'Starting salary recorded',
                $salary['currency'] !== $previous['currency'] => 'Salary currency changed',
                (int) $salary['monthly_minor'] > (int) $previous['monthly_minor'] => 'Salary increment',
                (int) $salary['monthly_minor'] < (int) $previous['monthly_minor'] => 'Salary reduction',
                default => 'Salary version recorded',
            };
            $comparison = $previous === null ? $amount : $this->money((int) $previous['monthly_minor'], $previous['currency']) . ' → ' . $amount;
            $events[] = $this->event($salary['effective_month'], $label, ['Monthly salary · ' . $comparison], $salary['created_at'], 'payroll');
            $previous = $salary;
        }
        return $events;
    }

    private function deductionEvents(array $employee, array $scope, DateTimeZone $zone): array
    {
        $events = [];
        foreach ((new EmployeeDeductionPlanModel())->listForOrganization($scope, (int) $employee['id']) as $draft) {
            $items = [
                $draft['label'],
                $this->money((int) $draft['amount_minor'], $draft['currency']) . ' per month · ' . $draft['months'] . ' month(s)',
                'First payroll month · ' . substr($draft['first_month'], 0, 7),
            ];
            $events[] = $this->event($this->localDate($draft['created_at'], $zone), 'Deduction draft created', $items, $draft['created_at'], 'payroll');
            if (! empty($draft['approved_at'])) {
                $events[] = $this->event($this->localDate($draft['approved_at'], $zone), 'Deduction plan marked approved',
                    [$draft['label']], $draft['approved_at'], 'payroll');
            }
            if (! empty($draft['closed_at'])) {
                $events[] = $this->event($this->localDate($draft['closed_at'], $zone), 'Deduction plan closed',
                    [$draft['label']], $draft['closed_at'], 'payroll');
            }
            if ($draft['cancelled_at'] !== null) {
                $events[] = $this->event($this->localDate($draft['cancelled_at'], $zone), 'Deduction draft cancelled',
                    array_filter([$draft['label'], $draft['cancellation_reason']]), $draft['cancelled_at'], 'payroll');
            }
        }
        return $events;
    }

    private function event(string $effectiveDate, string $label, array $items, string $recordedAt = '', string $category = 'employment'): array
    {
        return ['effective_date' => $effectiveDate, 'label' => $label, 'items' => $items, 'recordedAt' => $recordedAt, 'category' => $category];
    }

    private function assignmentName(array $names, int|string|null $id): string
    {
        return $id === null ? 'Unassigned' : ($names[$id] ?? '#' . $id);
    }

    private function localDate(string $instant, DateTimeZone $zone): string
    {
        return (new DateTimeImmutable($instant, new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');
    }

    private function money(int $minor, string $currency): string
    {
        return $currency . ' ' . intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
