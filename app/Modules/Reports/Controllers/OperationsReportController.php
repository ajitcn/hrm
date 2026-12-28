<?php

namespace App\Modules\Reports\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Reports\Services\ExcelReport;
use App\Modules\Reports\Services\OperationsReports;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class OperationsReportController extends OrganizationController
{
    public function index(int $company)
    {
        try {
            [$org, $scope, $permissions] = $this->authorize($company, 'overview');
            $options = array_filter(OperationsReports::OPTIONS, static fn (array $type): bool => in_array($type[1], $permissions, true)
                && ($type[1] !== 'leave_manage' || in_array('leave', $permissions, true)));
            if ($options === []) {
                return $this->denied();
            }
            $report = $this->request->getGet('report') ?? array_key_first($options);
            if (! is_string($report) || ! isset($options[$report])) {
                return $this->denied();
            }
            [, , , $allowed] = $this->authorize($company, $options[$report][1]);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$company/reports";
        $orgModel = new OrganizationReadModel();
        $branches = $orgModel->branches($scope);
        if ($allowed !== null) {
            $branches = array_filter($branches, static fn (array $item): bool => in_array((int) $item['id'], $allowed, true));
        }
        $branchIds = array_map('intval', array_column($branches, 'id'));
        $branch = RecordQuery::positiveId($this->request->getGet('branch')) ?? 0;
        if ($branch !== 0 && ! in_array($branch, $branchIds, true)) {
            return $this->denied();
        }
        $departments = $orgModel->catalog($scope, 'department');
        $department = RecordQuery::positiveId($this->request->getGet('department')) ?? 0;
        if ($department !== 0 && ! in_array($department, array_map('intval', array_column($departments, 'id')), true)) {
            return $this->denied();
        }
        $today = new DateTimeImmutable('today', new DateTimeZone($org['timezone']));
        $defaultStart = $today->format(in_array($report, ['attendance', 'work-hours'], true) ? 'Y-m-d' : 'Y-m-01');
        $defaultEnd = $today->format('Y-m-d');
        $start = $this->request->getGet('from') ?? $defaultStart;
        $end = $this->request->getGet('to') ?? $defaultEnd;
        $error = null;
        $data = ['columns' => [], 'rows' => []];
        $format = $this->request->getGet('format');
        try {
            $this->validateDates($start, $end);
            $data = (new OperationsReports(db_connect()))->build($report, $scope, $branch === 0 ? $branchIds : [$branch],
                $branchIds, $department, $start, $end);
            if ($format === 'xlsx') {
                return $this->response->download("$report.xlsx", (new ExcelReport())->render($data['columns'], $data['rows']), true)
                    ->setHeader('Cache-Control', 'private, no-store');
            }
            $dateColumns = array_keys(array_intersect($data['columns'], ['Work date', 'Effective date', 'Leave date', 'Starts', 'Ends']));
            foreach ($data['rows'] as &$row) {
                foreach ($dateColumns as $column) {
                    $row[$column] = display_date($row[$column]);
                }
            }
            unset($row);
            if ($format === 'print') {
                return $this->response->setHeader('Cache-Control', 'private, no-store')->setBody(view(
                    'App\Modules\Reports\Views\print', $data + ['title' => $options[$report][0], 'organization' => $org['name']] + compact('start', 'end'),
                    ['saveData' => false],
                ));
            }
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
            if ($format !== null) {
                return $this->response->setStatusCode(422)->setHeader('Cache-Control', 'no-store')->setBody(esc($error));
            }
        }
        $start = is_string($start) ? $start : $defaultStart;
        $end = is_string($end) ? $end : $defaultEnd;
        $query = ['report' => $report, 'from' => $start, 'to' => $end, 'branch' => $branch, 'department' => $department];
        $exports = [];
        if ($error === null && $data['rows'] !== []) {
            foreach (['xlsx' => 'Download Excel', 'print' => 'Print / save PDF'] as $key => $label) {
                $exports[] = ['label' => $label, 'href' => site_url($path) . '?' . http_build_query($query + ['format' => $key]), 'icon' => 'file'];
            }
        }
        $reportTabs = [];
        foreach ($options as $key => [$label]) {
            $reportTabs[] = ['label' => $label, 'current' => $report === $key,
                'href' => site_url($path) . '?' . http_build_query($report === $key ? $query : ['report' => $key])];
        }
        $activeFilterCount = (int) ($branch > 0) + (int) ($department > 0) + (int) ($start !== $defaultStart) + (int) ($end !== $defaultEnd);
        return $this->page($data + compact('org', 'permissions', 'path', 'report', 'branches', 'branch',
            'departments', 'department', 'start', 'end', 'error', 'reportTabs', 'activeFilterCount') + [
            'section' => 'attendance', 'navigationKey' => 'operations-reports', 'pageTitle' => 'Operations reports',
            'featureView' => 'App\Modules\Reports\Views\directory', 'heading' => $options[$report][0],
            'primaryRecordAction' => $exports[0] ?? null, 'secondaryRecordActions' => array_slice($exports, 1),
            'resetUrl' => site_url($path) . '?' . http_build_query(['report' => $report]),
            'reportNote' => match ($report) {
                'attrition' => 'Recorded exits divided by average opening and closing headcount. Groups use current home branch. Incomplete employment histories leave the rate unavailable.',
                'leave-balances' => 'Current ledger balances for the year of the end date.',
                'work-hours' => 'Completed intervals use their Tap In date and subtract recorded breaks. Unresolved days are listed in Attendance exceptions.',
                default => null,
            },
        ]);
    }

    private function validateDates(mixed $start, mixed $end): void
    {
        if (! is_string($start) || ! is_string($end) || ! AttendanceDates::validDate($start) || ! AttendanceDates::validDate($end)
            || $start < '1000-01-01' || $end < $start || (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days > 365) {
            throw new DomainException('Select a valid date range of up to one year.');
        }
    }
}
