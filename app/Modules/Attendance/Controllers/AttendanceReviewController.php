<?php

namespace App\Modules\Attendance\Controllers;

use App\Modules\Attendance\Models\AttendanceReviewModel;
use App\Modules\Attendance\Services\AttendanceReviewPresenter;
use App\Modules\Attendance\Services\AttendanceResolution;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Work\Services\WorkReportTasks;
use DateTimeImmutable;
use DomainException;

final class AttendanceReviewController extends OrganizationController
{
    public function index(int $id)
    {
        try {
            [$org, $scope, $permissions, $branchIds] = $this->authorize($id, 'attendance');
        } catch (DomainException) {
            return $this->denied();
        }

        $path = "organization/$id/attendance";
        $db = db_connect();
        $review = new AttendanceReviewModel($db);
        $todayByBranch = array_map(static function (array $branch) use ($path): array {
            $url = site_url($path) . '?' . http_build_query([
                'branch' => $branch['id'], 'date' => $branch['date'],
            ]);
            return $branch + ['allUrl' => $url, 'openUrl' => $url . '&status=open'];
        }, $review->todayByBranch($scope, new DateTimeImmutable(), $branchIds));
        $data = $review->listing($scope, [
            'branch' => $this->request->getGet('branch'),
            'employee' => $this->request->getGet('employee'),
            'q' => $this->request->getGet('q'),
            'date' => $this->request->getGet('date'),
            'status' => $this->request->getGet('status'),
            'page' => $this->request->getGet('page'),
        ], branchIds: $branchIds);
        $workReportTasks = [];
        $selectedEmployee = '';
        if ($data['attendanceFilters']['employee'] !== '') {
            $selectedEmployee = 'Record #' . $data['attendanceFilters']['employee'];
            if (isset($data['sessions'][0])) {
                $first = $data['sessions'][0];
                $selectedEmployee = $first['employee'] . ' · ' . ($first['employee_number'] ?? $selectedEmployee);
            }
        }
        if (in_array('tasks', $permissions, true)) {
            try {
                [, , , $taskBranches] = $this->authorize($id, 'tasks');
                $recorded = array_filter($data['sessions'], static fn (array $session): bool => $session['work_report'] !== null && $session['work_report'] !== '');
                $workReportTasks = (new WorkReportTasks($db))->forReports(
                    $scope, array_column($recorded, 'sort_id'), branches: $taskBranches,
                );
            } catch (DomainException) {
                // Keep attendance visible if the separate task grant was revoked.
            }
        }
        $presented = (new AttendanceReviewPresenter())->sessions($data['sessions'], $workReportTasks);
        $actor = (int) auth()->id();
        $presented['resolutionForms'] = (new AttendanceResolution($db))->attach(
            $presented['collection'], $org, $scope, $branchIds, $actor, false,
            AdminAccess::branchesFor(AdminAccess::organizationAccess($actor, $org), 'leave')
        );
        unset($data['sessions']);

        $filters = $data['attendanceFilters'];
        $appliedFilters = array_filter($filters, static fn (int|string $value): bool => $value !== '');
        $branches = array_column($data['attendanceBranches'], 'name', 'id');
        $branchQuery = isset($branches[$filters['branch']]) ? ['branch' => $filters['branch']] : [];
        $dateQuery = $filters['date'] === '' ? [] : ['date' => $filters['date']];
        $registerQuery = [];
        $monthQuery = [];
        if ($dateQuery !== []) {
            $date = new DateTimeImmutable($filters['date']);
            $registerQuery = ['from' => $date->format('Y-m-01'), 'to' => $date->format('Y-m-t')];
            $monthQuery = ['month' => $date->format('Y-m')];
        }
        $url = static fn (string $suffix = '', array $query = []): string => site_url($path . $suffix)
            . ($query === [] ? '' : '?' . http_build_query($query));
        $statusBase = $appliedFilters;
        unset($statusBase['status']);
        $statusTabs = [];
        foreach (['' => 'All sessions'] + AttendanceReviewModel::STATUSES as $value => $label) {
            $statusTabs[] = [
                'label' => $label,
                'href' => $url('', $statusBase + ($value === '' ? [] : ['status' => $value])),
                'current' => $filters['status'] === $value,
            ];
        }
        $filterContext = array_filter([
            $selectedEmployee,
            $branches[$filters['branch']] ?? '', display_date($filters['date']),
        ], static fn (string $value): bool => $value !== '');

        return $this->page($data + $presented + compact('org', 'permissions', 'todayByBranch', 'path', 'statusTabs') + [
            'section' => 'attendance',
            'pageDescription' => 'Review recorded punches and approved corrections by work date and branch.',
            'statusOptions' => AttendanceReviewModel::STATUSES,
            'selectedEmployee' => $selectedEmployee,
            'clearEmployeeUrl' => $url('', array_diff_key($appliedFilters, ['employee' => true, 'q' => true])),
            'activeFilterCount' => count($appliedFilters),
            'filterContext' => implode(' · ', $filterContext),
            'openSessionsUrl' => $url('', $branchQuery + ['status' => 'open']),
            'exportUrl' => $dateQuery === [] ? null : $url('/export', $appliedFilters),
            'primaryRecordAction' => ['label' => 'Attendance register', 'href' => $url('/register', $branchQuery + $registerQuery), 'icon' => 'list'],
            'secondaryRecordActions' => [
                ['label' => 'Attendance calendar', 'href' => $url('/register', $branchQuery + $registerQuery + ['view' => 'calendar']), 'icon' => 'calendar'],
                ['label' => 'Daily status', 'href' => $url('/daily', $branchQuery + $dateQuery)],
                ['label' => 'Correction inbox', 'href' => $url('/corrections')],
                ['label' => 'Employee verification', 'href' => $url('/verification', $branchQuery + $monthQuery)],
                ['label' => 'Month-end review', 'href' => $url('/month-end', $branchQuery + $monthQuery)],
            ],
        ]);
    }

    public function export(int $id)
    {
        try {
            [, $scope, , $branchIds] = $this->authorize($id, 'attendance');
        } catch (DomainException) {
            return $this->denied();
        }
        $filters = [];
        foreach (['branch', 'employee', 'q', 'date', 'status', 'page'] as $key) {
            $filters[$key] = $this->request->getGet($key);
        }
        try {
            $rows = (new AttendanceReviewModel(db_connect()))->listing($scope, $filters, true, $branchIds);
        } catch (DomainException $error) {
            return redirect()->to(site_url("organization/$id/attendance") . '?' . http_build_query($filters))
                ->with('admin_error', $error->getMessage());
        }
        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, ['Employee', 'Branch', 'Work date', 'Tap In (UTC)', 'Tap Out (UTC)', 'Time zone',
            'Approved start (UTC)', 'Approved end (UTC)'], ',', '"', '');
        $safeLabel = static fn (string $label): string => preg_match('/\A[\s\x00-\x1f]*[=+\-@]|\A[\t\r\n]/u', $label) ? "'" . $label : $label;
        foreach ($rows as $row) {
            fputcsv($stream, [$safeLabel($row['employee']), $safeLabel($row['branch_name']), $row['work_date'],
                $row['in_utc'], $row['out_utc'], $row['timezone'], $row['corrected_in_utc'], $row['corrected_out_utc']], ',', '"', '');
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        return $this->response->download('attendance.csv', $csv)->setHeader('Cache-Control', 'no-store');
    }

}
