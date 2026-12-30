<?php

namespace App\Modules\Attendance\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use App\Modules\Attendance\Services\AttendanceCorrectionPresenter;
use App\Modules\Attendance\Services\AttendanceCorrectionType;
use App\Modules\Attendance\Services\AttendanceCorrections;
use App\Modules\Attendance\Services\AttendanceReviewAccess;
use App\Modules\Organizations\Controllers\OrganizationController;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

final class CorrectionReviewController extends OrganizationController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->authorize($companyId, 'attendance');
        } catch (DomainException) {
            return $this->denied();
        }

        $actor = (int) auth()->id();
        $db = db_connect();
        $review = new AttendanceReviewAccess($db, $org, $actor);
        $presenter = new AttendanceCorrectionPresenter();
        $path = "organization/$companyId/attendance/corrections";
        $requestId = RecordQuery::positiveId($this->request->getGet('request'));
        $page = $requestId === null ? min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1) : 1;
        $reviewed = $this->request->getGet('view') === 'reviewed';
        $search = $requestId === null ? RecordQuery::search($this->request->getGet('q')) : '';
        $requestType = $requestId === null ? $this->requestType($this->request->getGet('request_type')) : '';
        $queue = (new AttendanceCorrectionModel($db))->queue(
            $scope, $branches, $review->reviewBranches(), $actor, ($page - 1) * 50, $reviewed, $requestId, $search, $requestType,
            $review->selfCorrectionBranches(),
        );
        $requests = [];
        foreach (array_slice($queue, 0, 50) as $row) {
            $employee = ['user_id' => $row['user_id'], 'branch_id' => $row['current_branch'], 'active' => $row['employee_active']];
            $manager = $row['manager_user_id'] === null ? null : (int) $row['manager_user_id'];
            if ($review->canReviewCorrection($employee, $row, $manager)
                || ((int) ($row['staff_submitted_by'] ?? 0) === $actor && $review->canReview($employee, (int) $row['branch_id'], $manager))) {
                $requests[] = $presenter->request($row);
            }
        }

        $filters = array_filter(['q' => $search, 'request_type' => $requestType], static fn (string $value): bool => $value !== '');
        $pendingUrl = site_url($path) . ($filters === [] ? '' : '?' . http_build_query($filters));
        $reviewedUrl = site_url($path) . '?' . http_build_query(['view' => 'reviewed'] + $filters);

        return $this->page($presenter->reviewDirectory($requests, $reviewed, $actor) + compact('org', 'permissions', 'path', 'page', 'reviewed', 'search', 'requestType', 'pendingUrl', 'reviewedUrl') + [
            'section' => 'attendance', 'navigationKey' => 'attendance-corrections',
            'featureView' => 'App\Modules\Attendance\Views\org_corrections',
            'pageTitle' => 'Attendance corrections',
            'pageDescription' => 'Compare recorded and proposed punch times before approving or rejecting a request.',
            'pager' => ['page' => $page, 'more' => count($queue) > 50, 'filters' => ['view' => $reviewed ? 'reviewed' : 'pending'] + $filters],
            'activeFilterCount' => count($filters), 'focused' => $requestId !== null, 'requestTypes' => AttendanceCorrectionType::LABELS,
            'primaryRecordAction' => ['label' => 'Attendance sessions', 'href' => site_url("organization/$companyId/attendance"), 'quiet' => true, 'icon' => 'list'],
        ]);
    }

    public function decide(int $companyId)
    {
        try {
            [$company, $scope, , $branches] = $this->authorize($companyId, 'attendance');
        } catch (DomainException) {
            return $this->denied();
        }
        $page = min(100000, filter_var($this->request->getPost('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1);
        $search = RecordQuery::search($this->request->getPost('q'));
        $requestType = $this->requestType($this->request->getPost('request_type'));
        $filters = array_filter(['q' => $search, 'request_type' => $requestType], static fn (string $value): bool => $value !== '');
        $redirect = redirect()->to(site_url("organization/$companyId/attendance/corrections") . '?' . http_build_query(
            ['page' => $page] + $filters,
        ));
        if ($this->input('from_inbox') === '1') {
            $inbox = array_filter([
                'page' => $page, 'q' => $search, 'type' => $this->input('type') === 'correction' ? 'correction' : '',
                'from' => $this->input('from'), 'to' => $this->input('to'),
            ], static fn ($value) => $value !== '');
            $redirect = redirect()->to(site_url("organization/$companyId/approvals") . '?' . http_build_query($inbox));
        }
        try {
            (new AttendanceCorrections(db_connect()))->decide(
                $company, $scope, $branches, (int) auth()->id(), $this->number('request_id') ?? 0,
                $this->input('decision'), $this->input('reason'),
            );
            return $redirect->with('admin_notice', 'Attendance correction reviewed.');
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Attendance decision failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to save this decision. Check the queue before retrying.');
        }
    }

    private function requestType(mixed $type): string
    {
        return is_string($type) && isset(AttendanceCorrectionType::LABELS[$type]) ? $type : '';
    }
}
