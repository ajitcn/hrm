<?php

namespace App\Modules\Attendance\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\AttendanceRosterModel;
use App\Modules\Attendance\Services\AttendanceDailyPresenter;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Attendance\Services\AttendanceDayStatus;
use App\Modules\Attendance\Services\AttendanceLeaveDays;
use App\Modules\Attendance\Services\AttendanceReviewAccess;
use App\Modules\Organizations\Controllers\OrganizationController;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class DailyAttendanceController extends OrganizationController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $branchIds] = $this->authorize($companyId, 'attendance');
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $roster = new AttendanceRosterModel($db);
        $branches = $roster->branches($scope, $branchIds);
        $status = new AttendanceDayStatus($db);
        $review = new AttendanceReviewAccess($db, $org, (int) auth()->id());
        $branch = filter_var($this->request->getGet('branch'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $zones = array_column($branches, 'timezone', 'id');
        $now = new DateTimeImmutable();
        $today = $now->setTimezone(new DateTimeZone($zones[$branch] ?? $org['timezone']))->format('Y-m-d');
        $date = $this->request->getGet('date');
        if (! is_string($date) || ! AttendanceDates::validDate($date)) {
            $date = $today;
        }
        $page = min(100000, filter_var($this->request->getGet('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1);
        $search = RecordQuery::search($this->request->getGet('q'));
        $employees = $roster->employees($scope, $branchIds, $branch, $page, $search);
        $rows = [];
        foreach (array_slice($employees, 0, 25) as $employee) {
            $daily = $status->evaluate($employee, $date, $now, includeTimeTotals: true);
            $manager = $employee['manager_user_id'] === null ? null : (int) $employee['manager_user_id'];
            $recordBranch = (int) ($daily['leave']['branch_id'] ?? $employee['branch_id']);
            $rows[] = $daily + [
                'name' => $employee['name'], 'branch' => $employee['branch_name'], 'number' => $employee['employee_number'], 'id' => (int) $employee['id'],
                'canReview' => $review->canReview($employee, $recordBranch, $manager),
            ];
        }
        $base = "organization/$companyId/attendance";
        $path = "$base/daily";
        $filters = ['date' => $date] + ($branch === 0 ? [] : ['branch' => $branch]) + ($search === '' ? [] : ['q' => $search]);
        $displayDate = display_date($date);
        $presented = (new AttendanceDailyPresenter())->directory($rows, site_url("organization/$companyId/leave"));
        return $this->page($presented + compact('org', 'permissions', 'branches', 'branch', 'date', 'displayDate', 'page', 'path', 'search') + [
            'section' => 'attendance', 'navigationKey' => 'attendance-daily',
            'featureView' => 'App\Modules\Attendance\Views\org_attendance_daily',
            'pageTitle' => 'Daily attendance status',
            'pageDescription' => 'Review attendance against scheduled shifts and approved leave for a work date.',
            'pager' => ['page' => $page, 'more' => count($employees) > 25, 'filters' => $filters],
            'portions' => AttendanceLeaveDays::PORTIONS,
            'activeFilterCount' => (int) ($branch !== 0) + (int) ($date !== $today) + (int) ($search !== ''),
            'primaryRecordAction' => ['label' => 'Attendance sessions', 'href' => site_url($base) . '?' . http_build_query($filters), 'quiet' => true, 'icon' => 'list'],
        ]);
    }

    public function recordLeave(int $companyId)
    {
        try {
            [$org, $scope, , $branches] = $this->authorize($companyId, 'attendance');
        } catch (DomainException) {
            return $this->denied();
        }
        $date = $this->input('work_date');
        $search = RecordQuery::search($this->request->getPost('q'));
        $query = http_build_query([
            'date' => AttendanceDates::validDate($date) ? $date : '',
            'branch' => max(0, (int) $this->input('branch')),
            'page' => max(1, min(100000, (int) $this->input('page'))),
        ] + ($search === '' ? [] : ['q' => $search]));
        $redirect = redirect()->to(site_url("organization/$companyId/attendance/daily") . '?' . $query);
        $actor = (int) auth()->id();
        $leave = new AttendanceLeaveDays(db_connect());
        try {
            if ($this->input('action') === 'revoke') {
                $leave->revoke($org, $scope, $branches, $actor, $this->number('leave_id') ?? 0, $this->input('reason'));
                return $redirect->with('admin_notice', 'Approved leave entry reversed.');
            }
            $leave->record($org, $scope, $this->number('employee_id') ?? 0, $actor, $date, $this->input('portion'),
                $this->input('reference'), $this->input('request_key'));
            return $redirect->with('admin_notice', 'Approved leave recorded.');
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Attendance leave write failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to save the leave entry. Check the attendance day before retrying.');
        }
    }
}
