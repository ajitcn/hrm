<?php

namespace App\Modules\Reports\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Attendance\Services\AttendanceDayStatus;
use App\Modules\Attendance\Services\AttendanceLeaveDays;
use App\Modules\Attendance\Services\AttendanceRecords;
use App\Modules\Duties\Services\FieldDuties;
use App\Modules\Expenses\Services\ExpenseClaims;
use App\Modules\Leave\Services\LeaveBalances;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Reports\Models\OperationsReportModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class OperationsReports
{
    public const OPTIONS = [
        'attendance' => ['Attendance exceptions', 'attendance'],
        'work-hours' => ['Recorded working hours', 'attendance'],
        'headcount' => ['Headcount and staff movement', 'employees'],
        'attrition' => ['Attrition by current branch cohort', 'employees'],
        'branch-movement' => ['Branch movement', 'attendance'],
        'leave' => ['Approved leave days', 'leave'],
        'leave-balances' => ['Leave balance snapshot', 'leave_manage'],
        'overtime' => ['Approved overtime', 'attendance'],
        'duties' => ['Field duties and cost centres', 'duties'],
        'expenses' => ['Approved expense items', 'expenses'],
    ];

    public function __construct(private BaseConnection $db)
    {
    }

    public function build(string $report, array $scope, array $selected, array $allowed, int $department, string $start, string $end): array
    {
        $model = new OperationsReportModel($this->db);
        [$columns, $rows] = match ($report) {
            'attendance' => [['Employee', 'Branch', 'Work date', 'Result'], $this->attendance($model, $scope, $selected, $department, $start, $end)],
            'work-hours' => [['Employee', 'Branch', 'Work date', 'Completed work minutes'], $this->attendance($model, $scope, $selected, $department, $start, $end, true)],
            'headcount' => [['Employee', 'Current branch', 'Department', 'Effective date', 'Record'], $this->headcount($model, $scope, $selected, $department, $start, $end)],
            'attrition' => [['Current branch', 'Opening headcount', 'Closing headcount', 'Recorded exits', 'Incomplete histories', 'Attrition'],
                $this->attrition($model, $scope, $selected, $department, $start, $end)],
            'branch-movement' => [['Work date', 'Employee', 'Home branch', 'Work branch'],
                array_map('array_values', $model->movements($scope, $selected, $department, $start, $end))],
            'leave' => [['Leave date', 'Portion', 'Employee', 'Branch'], array_map(
                static fn (array $r): array => [$r['work_date'], AttendanceLeaveDays::PORTIONS[$r['portion']], $r['employee'], $r['branch']],
                $model->leaveDays($scope, $selected, $department, $start, $end),
            )],
            'leave-balances' => [['Employee', 'Branch', 'Balance year', 'Leave type', 'Posted days', 'Available days', 'Pending days'],
                $this->leaveBalances($model, $scope, $selected, $department, (int) substr($end, 0, 4))],
            'overtime' => [['Work date', 'Approved minutes', 'Status', 'Employee', 'Branch'], array_map(
                static fn (array $r): array => [$r['work_date'], (int) $r['minutes'], ucfirst($r['status']), $r['employee'], $r['branch']],
                $model->overtime($scope, $selected, $department, $start, $end),
            )],
            'duties' => [['Duty', 'Starts', 'Ends', 'Cost centre', 'Status', 'Employee', 'Work branch'], array_map(
                static fn (array $r): array => [$r['title'], $r['starts_on'], $r['ends_on'], $r['cost_center'],
                    FieldDuties::STATUSES[$r['status']], $r['employee'], $r['work_branch'] ?? 'Off site'],
                $model->duties($scope, $selected, $allowed, $department, $start, $end),
            )],
            'expenses' => [['Claim', 'Employee', 'Branch', 'Approved item amount', 'Status'], array_map(
                static fn (array $r): array => [$r['id'], $r['employee'], $r['branch'],
                    EmployeePayrollProfilePresenter::money((int) $r['amount_minor'], $r['currency']), ExpenseClaims::STATUSES[$r['status']]],
                $model->expenses($scope, $selected, $department, $start, $end),
            )],
        };
        if (count($rows) > 1000) {
            throw new DomainException('Narrow the date range, branch or department to export up to 1,000 rows.');
        }
        return compact('columns', 'rows');
    }

    private function leaveBalances(OperationsReportModel $model, array $scope, array $branches, int $department, int $year): array
    {
        $people = $model->people($scope, $branches, $department)->where('hr_employees.active', 1)->get(101)->getResultArray();
        if (count($people) > 100) {
            throw new DomainException('Choose a smaller branch or department for the balance snapshot.');
        }
        $balances = new LeaveBalances($this->db);
        $rows = [];
        foreach ($people as $person) {
            foreach ($balances->overview($scope + $person, $year) as $balance) {
                if ($balance['archived'] && $balance['posted'] === '0' && $balance['pending'] === '0') {
                    continue;
                }
                $rows[] = [$person['name'], $person['branch'], $year, $balance['name'], $balance['posted'] ?? '—',
                    $balance['available'] ?? '—', $balance['pending']];
            }
        }
        return $rows;
    }

    private function attendance(
        OperationsReportModel $model, array $scope, array $branches, int $dept, string $start, string $end, bool $hours = false,
    ): array
    {
        $people = $model->people($scope, $branches, $dept)->where('hr_employees.active', 1)->get(101)->getResultArray();
        $first = new DateTimeImmutable($start, new DateTimeZone('UTC'));
        $last = new DateTimeImmutable($end, new DateTimeZone('UTC'));
        if ((count($people) * ($first->diff($last)->days + 1)) > 500 || count($people) > 100) {
            throw new DomainException('Narrow the attendance report to 100 employees and 500 employee-days.');
        }
        $status = new AttendanceDayStatus($this->db);
        $attendance = new AttendanceRecords($this->db);
        $now = new DateTimeImmutable();
        $rows = [];
        for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            foreach ($people as $employee) {
                if ($hours) {
                    $minutes = $attendance->completedMinutesOn($scope + $employee, $date, (int) $employee['branch_id']);
                    if ($minutes !== null && $minutes > 0) {
                        $rows[] = [$employee['name'], $employee['branch'], $date, $minutes];
                    }
                    continue;
                }
                $facts = $status->evaluate($scope + $employee, $date, $now);
                $flags = [];
                if ($facts['late']) {
                    $flags[] = 'Late arrival';
                }
                if ($facts['earlyDeparture']) {
                    $flags[] = 'Early departure';
                }
                if ($facts['emergencyReport'] !== null) {
                    $flags[] = $facts['emergencyReport'];
                }
                if (in_array($facts['label'], ['Absent', 'Half-day', 'Needs verification', 'Correction pending', 'Missing checkout'], true)) {
                    $flags[] = $facts['label'];
                }
                if ($flags !== []) {
                    $rows[] = [$employee['name'], $employee['branch'], $date, implode(', ', $flags)];
                }
            }
        }
        return $rows;
    }

    private function headcount(OperationsReportModel $model, array $scope, array $branches, int $dept, string $start, string $end): array
    {
        $people = array_column($model->people($scope, $branches, $dept)->get(1001)->getResultArray(), null, 'id');
        if (count($people) > 1000) {
            throw new DomainException('Choose a smaller branch or department for this report.');
        }
        $rows = [];
        foreach ($people as $employee) {
            $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
            $starts = $profile['start_date'] ?? null;
            $line = [$employee['name'], $employee['branch'], $employee['department'] ?? ''];
            if ((int) $employee['active'] === 1) {
                $rows[] = [...$line, '', 'Current active record'];
            }
            if (is_string($starts) && AttendanceDates::validDate($starts) && $starts >= $start && $starts <= $end) {
                $rows[] = [...$line, $starts, 'Recorded joining date'];
            }
        }
        foreach ($model->exits($scope, array_keys($people), $start, $end) as $exit) {
            $employee = $people[$exit['employee_id']];
            $rows[] = [$employee['name'], $employee['branch'], $employee['department'] ?? '', $exit['effective_date'], 'Recorded exit'];
        }
        return $rows;
    }

    private function attrition(OperationsReportModel $model, array $scope, array $branches, int $dept, string $start, string $end): array
    {
        $people = $model->people($scope, $branches, $dept)->get(1001)->getResultArray();
        if (count($people) > 1000) {
            throw new DomainException('Choose a smaller branch or department for attrition.');
        }
        $events = [];
        foreach ($model->employmentEvents($scope, array_column($people, 'id'), $end) as $event) {
            $events[$event['employee_id']][] = $event;
        }
        $cohorts = [];
        foreach ($people as $person) {
            $branch = (int) $person['branch_id'];
            $cohorts[$branch] ??= ['branch' => $person['branch'], 'open' => 0, 'close' => 0, 'exits' => 0, 'unknown' => 0];
            $history = $events[$person['id']] ?? [];
            $cohorts[$branch]['exits'] += count(array_filter($history,
                static fn (array $event): bool => $event['kind'] === 'exited' && $event['effective_date'] >= $start));
            $profile = json_decode($person['onboarding_profile'] ?? '', true) ?: [];
            $joined = $profile['start_date'] ?? null;
            if (! is_string($joined) || ! AttendanceDates::validDate($joined)) {
                $cohorts[$branch]['unknown']++;
                continue;
            }
            $opening = $joined < $start;
            $closing = $joined <= $end;
            foreach ($history as $event) {
                $date = $event['effective_date'];
                if ($date < $joined) {
                    $cohorts[$branch]['unknown']++;
                    continue 2;
                }
                $closing = in_array($event['kind'], ['rehired', 'reactivated'], true);
                if ($date < $start) {
                    $opening = $closing;
                }
            }
            if ($history === [] && ! $person['active'] && $joined <= $end) {
                $cohorts[$branch]['unknown']++;
                continue;
            }
            $cohorts[$branch]['open'] += (int) $opening;
            $cohorts[$branch]['close'] += (int) $closing;
        }
        return array_map(static function (array $row): array {
            $denominator = $row['open'] + $row['close'];
            return [...array_values($row), $row['unknown'] > 0 || $denominator === 0
                ? 'Unavailable' : number_format(200 * $row['exits'] / $denominator, 2) . '%'];
        }, array_values($cohorts));
    }
}
