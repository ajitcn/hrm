<?php

namespace App\Modules\Attendance\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\WorkFromHomeModel;
use App\Modules\Attendance\Services\AttendanceReviewAccess;
use App\Modules\Attendance\Services\WorkFromHome;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Services\LeaveSchedule;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use DomainException;

final class WorkFromHomeController extends OrganizationRecordController
{
    public function index(?int $company = null)
    {
        try {
            [$scope, $owner, $org, $permissions, $branches, $path] = $this->access($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), WorkFromHome::STATUS);
        $requestId = RecordQuery::positiveId($this->request->getGet('request'));
        $page = $requestId === null ? min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1) : 1;
        $queryFilters = array_replace($filters, ['status' => array_search($filters['status'], WorkFromHome::STATUS, true) ?: '']);
        [$requests, $total] = (new WorkFromHomeModel())->directory($scope, $branches, $owner, $queryFilters, $page, $requestId);
        $review = $org === null ? null : new AttendanceReviewAccess(db_connect(), $org, (int) auth()->id());
        $employees = new EmployeeModel();
        $rows = [];
        $editors = [];
        foreach ($requests as $request) {
            $id = (int) $request['id'];
            $decisions = [];
            if ($request['status'] === 'pending') {
                $employee = $employees->requireInOrganization($scope, (int) $request['employee_id']);
                $canAct = $owner !== null || $review->canReview($employee, (int) $request['branch_id'], $employees->reportingManagerAccount($employee));
                if ($canAct) {
                    $decisions = $owner === null ? ['approved' => 'Approve', 'declined' => 'Decline'] : ['withdrawn' => 'Withdraw'];
                }
            }
            $label = $decisions === [] ? 'View request' : ($owner === null ? 'Review request' : 'Withdraw request');
            $portion = LeaveSchedule::PORTIONS[$request['portion']];
            $state = ['badge' => WorkFromHome::STATUS[$request['status']], 'tone' => match ($request['status']) {
                'pending' => 'warning', 'approved' => 'success', 'declined' => 'danger', default => 'neutral',
            }];
            $rows[] = [
                'name' => $request['employee_name'], 'subtitle' => $request['branch_name'],
                'cells' => [['date' => $request['work_date']], $portion, $state],
                'actions' => [['label' => $label, 'href' => "#wfh-$id", 'editor' => true, 'quiet' => true, 'compact' => true]],
            ];
            $editors[] = [
                'label' => $label, 'id' => $id, 'context' => $request['employee_name'] . ' · ' . display_date($request['work_date']),
                'state' => $state, 'portion' => $portion, 'actions' => $decisions,
                'notes' => array_filter(['Request reason' => $request['reason'], 'Decision reason' => $request['decision_reason']]),
            ];
        }
        $collection = [
            'key' => 'work-from-home', 'heading' => 'Work-from-home requests', 'nameColumn' => 'Employee',
            'columns' => ['Work date', 'Portion', 'Status'], 'rows' => $rows, 'responsiveRows' => true,
            'meta' => RecordQuery::countLabel(count($rows), $total, 'request', 'requests'),
            'empty' => 'No work-from-home requests match this view.',
        ];
        $feature = 'App\Modules\Attendance\Views\work_from_home';
        $data = compact('collection', 'editors', 'path', 'org', 'permissions') + [
            'search' => $filters + ['path' => $path, 'label' => 'Employee or date', 'statuses' => array_values(WorkFromHome::STATUS),
                'resetUrl' => site_url($path), 'activeCount' => count(array_filter($filters))],
            'pager' => ['page' => $page, 'more' => $page * WorkFromHomeModel::PAGE_SIZE < $total, 'filters' => array_filter($filters)],
            'returnFilters' => ['q' => $filters['q'], 'status' => $filters['status'], 'page' => (string) $page],
            'tabs' => RecordQuery::statusTabs($path, ['' => 'All requests'] + array_combine(WorkFromHome::STATUS, WorkFromHome::STATUS), $filters['status'], $filters['q']),
            'portions' => LeaveSchedule::PORTIONS, 'key' => bin2hex(random_bytes(16)),
            'primaryRecordAction' => $org !== null ? null : ['label' => 'Request WFH', 'href' => '#wfh-new', 'editor' => true, 'icon' => 'plus'],
        ];
        if ($org === null) {
            return $this->selfRecordPage('components/self_record_page', [
                'title' => 'My work-from-home requests', 'feature' => $feature, 'featureData' => $data,
                'primaryRecordAction' => $data['primaryRecordAction'],
            ]);
        }
        return $this->page($data + [
            'section' => 'attendance', 'navigationKey' => 'work-from-home', 'pageTitle' => 'Work from home', 'featureView' => $feature,
        ]);
    }

    public function request()
    {
        try {
            [$employee] = $this->access(null);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->recordWrite('my-wfh', function () use ($employee): void {
            (new WorkFromHome(db_connect()))->request($employee, (int) auth()->id(), $this->request->getPost());
        }, 'Work-from-home request submitted.');
    }

    public function teamDecision(int $company, int $id)
    {
        return $this->decide($id, $company);
    }

    public function decide(int $id, ?int $company = null)
    {
        try {
            [$scope, $owner, $org, , $branches, $path] = $this->access($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $filters = RecordQuery::filters($this->request->getPost('q'), $this->request->getPost('status'), WorkFromHome::STATUS);
        $page = min(100000, RecordQuery::positiveId($this->request->getPost('page')) ?? 1);
        $query = array_filter($filters, static fn (string $value): bool => $value !== '') + ($page > 1 ? ['page' => $page] : []);
        $return = $path . ($query === [] ? '' : '?' . http_build_query($query));
        return $this->recordWrite($return, function () use ($scope, $owner, $org, $branches, $id): void {
            (new WorkFromHome(db_connect()))->decide($scope, $org, $branches, $owner, (int) auth()->id(), $id, $this->request->getPost());
        }, 'Work-from-home request updated.');
    }

    private function access(?int $company): array
    {
        if ($company !== null) {
            [$org, $scope, $permissions, $branches] = $this->authorize($company, 'attendance');
            return [$scope, null, $org, $permissions, $branches, "organization/$company/attendance/wfh"];
        }
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id()) ?? throw new DomainException('Employee access denied.');
        return [$employee, (int) $employee['id'], null, [], null, 'my-wfh'];
    }
}
