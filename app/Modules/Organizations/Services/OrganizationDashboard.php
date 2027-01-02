<?php

namespace App\Modules\Organizations\Services;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Approvals\Models\ApprovalInboxModel;
use App\Modules\Approvals\Services\ApprovalInboxPresenter;
use App\Modules\Approvals\Services\ApprovalReviewScope;
use App\Modules\Attendance\Models\AttendanceRosterModel;
use App\Modules\Employees\Models\EmployeeDeductionPlanModel;
use App\Modules\Employees\Services\EmployeeDeductionPresenter;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Services\PayrollStatutoryPolicies;
use App\Modules\Reports\Models\OperationsReportModel;
use App\Modules\Reports\Services\OrganizationOperationsOverview;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class OrganizationDashboard
{
    private const PERIODS = [7, 14, 30];

    public function __construct(private BaseConnection $db)
    {
    }

    public function build(array $org, array $scope, array $access, int $actor, array $query, DateTimeImmutable $now): array
    {
        $base = site_url("organization/{$scope['company_id']}");
        $active = array_column((new AttendanceRosterModel($this->db))->branches($scope, null), null, 'id');
        $employeeBranches = $this->authorizedBranches($access, $active, 'employees');
        $attendanceBranches = $this->authorizedBranches($access, $active, 'attendance');
        $leaveBranches = $this->authorizedBranches($access, $active, 'leave');
        $branchAccess = $this->authorizedBranches($access, $active, 'branches');
        $available = array_intersect_key($active, array_flip([...$employeeBranches, ...$attendanceBranches, ...$leaveBranches, ...$branchAccess]));
        $branch = RecordQuery::positiveId($query['branch'] ?? null) ?? 0;
        if ($branch !== 0 && ! isset($available[$branch])) {
            throw new DomainException('Dashboard branch access denied.');
        }
        $days = $this->period($query['days'] ?? null);
        $end = $now->setTimezone(new DateTimeZone($available[$branch]['timezone'] ?? $org['timezone']))->setTime(0, 0);
        $start = $end->modify('-' . ($days - 1) . ' days');
        $selectedEmployees = $this->selected($employeeBranches, $branch);
        $selectedAttendance = $this->selected($attendanceBranches, $branch);
        $selectedLeave = $this->selected($leaveBranches, $branch);
        $records = new OrganizationReadModel($this->db);
        $departmentRows = $selectedEmployees === [] ? [] : $records->activeHeadcountByDepartment($scope, $selectedEmployees);
        $daily = $selectedAttendance === [] ? null : (new OrganizationOperationsOverview($this->db))
            ->today($scope, $attendanceBranches, $leaveBranches, $branch, $now, includeSessionCounts: false);
        $todayAttendance = $selectedAttendance === [] ? null : (new DashboardAttendance($this->db))->build(
            $scope, array_intersect_key($active, array_flip($attendanceBranches)),
            array_intersect_key($active, array_flip($selectedAttendance)), $now, "$base/overview", $branch, $days, $query,
        );
        if ($daily !== null) {
            foreach ($daily['rows'] as $index => $row) {
                $daily['rows'][$index]['employeeUrl'] = $todayAttendance['branchLinks'][$row['id']];
                $daily['rows'][$index]['todayTotals'] = $todayAttendance['branchTotals'][$row['id']];
                $daily['rows'][$index]['measureLinks'] = $todayAttendance['measureLinks'][$row['id']];
                $daily['rows'][$index]['measureGroups'] = [
                    'summary' => ['in' => 'Tapped in', 'out' => 'Tapped out', 'clocked-in' => 'Clocked in'],
                    'details' => ['late' => 'Late', 'absent' => 'Absent', 'missing-out' => 'Missing Tap Out',
                        'waiting' => 'Awaiting Tap In', 'half' => 'Half-day', 'pending' => 'Correction pending'],
                ];
            }
            $settingsBranches = AdminAccess::branchesFor($access, 'branch_defaults') ?? [];
            $settingsBranch = in_array('settings', $access['company'], true) ? 0
                : ($branch === 0 ? ($settingsBranches[0] ?? null) : (in_array($branch, $settingsBranches, true) ? $branch : null));
            $todayAttendance['graceSettingsUrl'] = $settingsBranch === null ? null
                : "$base/settings/defaults/work?branch=$settingsBranch#defaults-editor";
        }
        $approvals = $this->approvals($scope, $org, $actor, $base);
        $metrics = $this->metrics($base, $scope, $access, $branchAccess, $branch, $selectedEmployees, $departmentRows, $approvals);
        $group = $branch === 0 ? 'All accessible branches' : $available[$branch]['name'];
        $periodLinks = [];
        $listFilters = array_filter([
            'attendance_status' => $todayAttendance['status'] ?? '',
            'attendance_q' => $todayAttendance['search'] ?? '',
        ], static fn (string $value): bool => $value !== '');
        foreach (self::PERIODS as $period) {
            $periodLinks[$period] = "$base/overview?" . http_build_query(array_filter(['branch' => $branch, 'days' => $period]) + $listFilters);
        }
        return compact('metrics', 'daily', 'approvals', 'todayAttendance') + [
            'calendar' => $selectedLeave === [] ? null : (new DashboardCalendar($this->db))->upcoming(
                $scope, array_intersect_key($active, array_flip($selectedLeave)), $branch, $end, $base,
            ),
            'attendance' => $selectedAttendance === [] ? null : $this->trend('attendance', $scope, $attendanceBranches, $selectedAttendance, $branch, $start, $end, $base),
            'leave' => $selectedLeave === [] ? null : $this->trend('leave', $scope, $leaveBranches, $selectedLeave, $branch, $start, $end, $base),
            'workforce' => $selectedEmployees === [] ? null : (new DashboardCharts())->workforce($departmentRows, $base, $branch),
            'payroll' => $this->payroll($org, $scope, $access, $base, $now),
            'deductionPlans' => $this->deductionPlans($org, $scope, $access, $branch, $actor, $now),
            'filters' => [
                'listFilters' => $listFilters,
                'branch' => $branch, 'branches' => $available, 'days' => $days, 'periods' => self::PERIODS,
                'periodLinks' => $periodLinks, 'today' => $end->format('D, d-m-Y'),
                'path' => "$base/overview", 'context' => $group, 'count' => (int) ($branch > 0) + (int) ($days !== 14),
                'range' => $start->format('d-m-Y') . ' – ' . $end->format('d-m-Y'),
                'canSelectPeriod' => $attendanceBranches !== [] || $leaveBranches !== [],
            ],
        ];
    }

    private function deductionPlans(array $org, array $scope, array $access, int $branch, int $actor, DateTimeImmutable $now): array
    {
        $model = new EmployeeDeductionPlanModel($this->db);
        $allowedBranches = AdminAccess::intersectBranches(AdminAccess::branchesFor($access, 'employees'), AdminAccess::branchesFor($access, 'payroll_inputs'));
        if ($allowedBranches === [] || ! $model->lifecycleAvailable()) {
            return [];
        }
        $month = $now->setTimezone(new DateTimeZone($org['timezone']))->format('Y-m-01');
        $presenter = new EmployeeDeductionPresenter($org['currency'], $org['timezone']);
        $rows = [];
        $editors = [];
        foreach ($model->dueForClosure($scope, $month, $branch ?: null, $actor, $allowedBranches) as $record) {
            $plan = $presenter->plan($record);
            $rows[] = [
                'name' => $record['employee_name'], 'subtitle' => $plan['label'],
                'cells' => [$plan['description'], $plan['monthly']],
                'actions' => [['label' => 'Review and close', 'href' => '#close-plan-' . $plan['id'], 'icon' => 'audit', 'editor' => true]],
            ];
            $editors[] = $plan + [
                'employee' => $record['employee_name'],
                'path' => "organization/{$scope['company_id']}/employees/{$record['employee_id']}/deductions",
            ];
        }
        if ($rows === []) {
            return [];
        }
        return [
            'editors' => $editors,
            'collection' => [
                'key' => 'deduction-plans-ready-to-close', 'heading' => 'Deduction plans ready to close',
                'nameColumn' => 'Employee', 'columns' => ['Plan period', 'Monthly estimate'], 'rows' => $rows, 'responsiveRows' => true,
                'meta' => RecordQuery::countLabel(count($rows), count($rows), 'plan', 'plans'),
                'empty' => 'No plans ready to close.',
            ],
        ];
    }

    private function authorizedBranches(array $access, array $active, string $permission): array
    {
        if (! in_array($permission, $access['permissions'], true)) {
            return [];
        }
        $activeIds = array_map('intval', array_keys($active));
        $branches = AdminAccess::branchesFor($access, $permission);
        return $branches === null ? $activeIds : array_values(array_intersect($activeIds, $branches));
    }

    private function selected(array $branches, int $branch): array
    {
        return $branch === 0 ? $branches : array_values(array_intersect($branches, [$branch]));
    }

    private function period(mixed $period): int
    {
        $value = RecordQuery::positiveId($period);
        return in_array($value, self::PERIODS, true) ? $value : 14;
    }

    private function approvals(array $scope, array $org, int $actor, string $base): ?array
    {
        $sources = (new ApprovalReviewScope($this->db))->forOrganization($org, $actor);
        if ($sources === []) {
            return null;
        }
        $counts = (new ApprovalInboxModel($this->db))->pendingCounts($scope, $sources, $actor);
        $total = array_sum($counts);
        arsort($counts);
        $rows = [];
        foreach ($counts as $kind => $count) {
            $rows[] = ['name' => ApprovalInboxPresenter::TYPES[$kind], 'count' => $count, 'width' => $count * 100 / max(1, $total),
                'href' => "$base/approvals?" . http_build_query(['type' => $kind])];
        }
        return compact('rows', 'total') + [
            'href' => "$base/approvals",
            'correctionCount' => $counts['correction'] ?? 0,
            'correctionUrl' => "$base/approvals?type=correction",
        ];
    }

    private function metrics(
        string $base, array $scope, array $access, array $branchAccess, int $branch,
        array $employees, array $departmentRows, ?array $approvals,
    ): array {
        $metrics = [];
        if ($employees !== []) {
            $metrics[] = ['label' => 'Active employees', 'context' => $branch > 0 ? 'Selected branch' : 'Accessible branches', 'count' => array_sum(array_column($departmentRows, 'people')),
                'icon' => 'people', 'tone' => 'accent', 'href' => "$base/employees" . ($branch > 0 ? "?branch=$branch" : '')];
        }
        if ($approvals !== null) {
            $metrics[] = ['label' => 'Pending reviews', 'context' => 'Your approval scope', 'count' => $approvals['total'], 'icon' => 'audit', 'tone' => 'amber', 'href' => $approvals['href']];
        }
        if ($branch === 0 && in_array('users', $access['company'], true) && count($metrics) < 5) {
            $invitations = (new OrganizationReadModel($this->db))->overviewMetrics($scope, ['users']);
            $metrics[] = ['label' => 'Pending invitations', 'context' => 'Organization-wide', 'count' => $invitations['users'][2],
                'icon' => 'mail', 'tone' => 'rose', 'href' => "$base/users"];
        }
        if ($branchAccess !== [] && $branch === 0) {
            $metrics[] = ['label' => 'Active branches', 'context' => 'Within your access', 'count' => count($branchAccess), 'icon' => 'building', 'tone' => 'violet', 'href' => "$base/branches"];
        }
        return $metrics;
    }

    private function trend(string $kind, array $scope, array $allowed, array $selected, int $branch, DateTimeImmutable $start, DateTimeImmutable $end, string $base): array
    {
        // Fetch the preceding period with the same scope and a single query per series.
        $days = (int) $start->diff($end)->days + 1;
        $from = $start->modify("-{$days} days")->format('Y-m-d');
        $to = $end->format('Y-m-d');
        $model = new OperationsReportModel($this->db);
        $counts = $kind === 'attendance'
            ? $model->attendanceTrend($scope, $allowed, $selected, $from, $to)
            : $model->leaveTrend($scope, $allowed, $selected, $from, $to);

        return (new DashboardCharts())->trend($kind, $counts, $start, $end, $base, $branch);
    }

    private function payroll(array $org, array $scope, array $access, string $base, DateTimeImmutable $now): ?array
    {
        // Match the company-wide access required by Final payroll before querying payroll data.
        $model = new PayrollFinalRunModel($this->db);
        if (array_diff(['employees', 'payroll_inputs', 'attendance', 'leave'], $access['company']) !== []
            || ! PayrollStatutoryPolicies::supportsCountry($org) || ! $model->ready()) {
            return null;
        }
        $month = $now->setTimezone(new DateTimeZone($org['timezone']));
        $run = $model->activeStatus($scope, $month->format('Y-m-01'));
        return [
            'period' => $month->format('F Y'), 'href' => "$base/payroll/final?month=" . $month->format('Y-m'),
            'status' => match (true) {
                $run === null => 'No final run yet',
                $run['state'] === 'pending' => 'Awaiting approval',
                ! empty($run['settled_at']) => 'Settlement recorded',
                ! empty($run['published_at']) => 'Payslips published',
                default => 'Run locked',
            },
        ];
    }
}
