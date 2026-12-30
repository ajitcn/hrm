<?php

namespace App\Modules\Attendance\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\AttendanceMonthModel;
use App\Modules\Attendance\Models\AttendanceMonthReviewModel;
use App\Modules\Attendance\Services\AttendanceMonthPresenter;
use App\Modules\Attendance\Services\AttendanceMonthReview;
use App\Modules\Attendance\Services\AttendanceResolution;
use App\Modules\Employees\Models\EmployeeNumberModel;
use App\Modules\Organizations\Controllers\OrganizationController;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class AttendanceMonthController extends OrganizationController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $branchIds] = $this->authorize($companyId, 'attendance');
            $db = db_connect();
            $branches = array_column((new AttendanceMonthModel($db))->branches($scope, $branchIds), null, 'id');
            $selection = $this->request->getGet('branch');
            $branchId = $selection === null || $selection === '' ? array_key_first($branches) : RecordQuery::positiveId($selection);
            if ($selection !== null && $selection !== '' && ! isset($branches[$branchId])) {
                return $this->denied();
            }
        } catch (DomainException) {
            return $this->denied();
        }

        $path = "organization/$companyId/attendance/month-end";
        $presenter = new AttendanceMonthPresenter($path, $companyId);
        $data = compact('org', 'permissions') + [
            'section' => 'attendance', 'navigationKey' => 'attendance-month-end',
            'pageTitle' => 'Attendance month-end', 'pageDescription' => 'Resolve exceptions by branch. Clear months become ready for payroll automatically.',
            'featureView' => 'App\Modules\Attendance\Views\org_attendance_month',
        ];
        if ($branchId === null) {
            return $this->page($data + ['monthReport' => null]);
        }

        $branch = $branches[$branchId];
        $now = new DateTimeImmutable();
        $defaultMonth = $now->setTimezone(new DateTimeZone($branch['timezone']))->modify('first day of previous month')->format('Y-m');
        $month = $this->request->getGet('month');
        try {
            $start = AttendanceMonthReview::start(is_string($month) && $month !== '' ? $month : $defaultMonth, $branch['timezone']);
        } catch (DomainException) {
            return redirect()->to(site_url($path) . '?' . http_build_query(['branch' => $branchId]))
                ->with('admin_error', 'Choose a valid attendance month.');
        }

        $actor = (int) auth()->id();
        $service = new AttendanceMonthReview($db);
        $includeRequests = $this->includesLeave($companyId, (int) $branchId, $permissions);
        $canReview = $service->canRecord($org, $actor, (int) $branchId);
        $report = $service->report($scope, (int) $branchId, $start, $actor, $includeRequests);
        $filters = $presenter->filters($this->request->getGet());
        // Display identifiers only for employees in this scoped report, outside the review hash.
        $numbers = $filters['view'] === 'history' || ! $report['people'] ? [] : array_column(
            (new EmployeeNumberModel($db))->forOrganization($scope, array_keys($report['people']), []),
            'number', 'employee_id'
        );
        $reviews = new AttendanceMonthReviewModel($db);
        $latest = $reviews->latest($scope, (int) $branchId, $start->format('Y-m-d'));
        $history = $filters['view'] === 'history' ? $reviews->history($scope, (int) $branchId, $start->format('Y-m-d'), $filters['page']) : [];
        $block = $canReview && $branch['archived_at'] === null ? $service->reviewBlock($report, $start, $now) : null;
        $monthReport = $presenter->pageData(
            $branch, $branches, $start, $report, $latest, $history, $filters, $includeRequests, $canReview, $block, $actor, $defaultMonth,
            $numbers,
        );
        $resolutionForms = (new AttendanceResolution($db))->attach(
            $monthReport['collection'], $org, $scope, $branchIds, $actor, true, $includeRequests ? [$branchId] : []
        );
        $verification = ['label' => 'Employee verification', 'href' => $monthReport['verificationUrl'], 'icon' => 'audit', 'quiet' => true];
        $pageActions = [
            ...($monthReport['ready'] ? [$verification, ...$monthReport['actions']] : [...$monthReport['actions'], $verification]),
            ['label' => 'Attendance calendar', 'href' => $monthReport['calendarUrl'], 'icon' => 'calendar'],
            ['label' => 'Daily status', 'href' => $monthReport['dailyUrl'], 'icon' => 'clock'],
        ];
        return $this->page($data + [
            'monthReport' => $monthReport, 'resolutionForms' => $resolutionForms, 'primaryRecordAction' => $pageActions[0],
            'secondaryRecordActions' => array_slice($pageActions, 1),
        ]);
    }

    public function save(int $companyId)
    {
        try {
            [$org, $scope, , $branchIds] = $this->authorize($companyId, 'attendance');
            $branch = $this->number('branch') ?? 0;
        } catch (DomainException) {
            return $this->denied();
        }
        $service = new AttendanceMonthReview(db_connect());
        $actor = (int) auth()->id();
        if ($branch === 0 || ($branchIds !== null && ! in_array($branch, $branchIds, true))
            || ! $service->canRecord($org, $actor, $branch)) {
            return $this->denied();
        }

        $month = $this->input('month');
        $query = ['branch' => $branch, 'month' => $month];
        $redirect = redirect()->to(site_url("organization/$companyId/attendance/month-end") . '?' . http_build_query($query));
        try {
            $expected = filter_var($this->request->getPost('revision'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($expected === false) {
                throw new DomainException('Reload the month before changing its review.');
            }
            $action = $this->input('action');
            $service->save(
                $scope, $branch, $month, $actor, $action,
                $expected, $this->input('source_hash'), $this->input('reason'), new DateTimeImmutable(),
            );
            return $redirect->with('admin_notice', $action === 'reopened' ? 'Attendance review reopened.' : 'Attendance review recorded.');
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Month-end attendance review failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to save the attendance review. Reload the month before trying again.');
        }
    }

    private function includesLeave(int $companyId, int $branch, array $permissions): bool
    {
        if (! in_array('leave', $permissions, true)) {
            return false;
        }
        try {
            [, , , $leaveBranches] = $this->authorize($companyId, 'leave');
            return $leaveBranches === null || in_array($branch, $leaveBranches, true);
        } catch (DomainException) {
            return false;
        }
    }
}
