<?php

namespace App\Modules\Leave\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Leave\Services\LeavePresenter;
use App\Modules\Leave\Services\LeaveReviewAccess;
use App\Modules\Leave\Services\LeaveWorkflow;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DateTimeImmutable;
use DomainException;

final class LeaveInboxController extends LeaveController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->authorize($companyId, 'leave');
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $actor = (int) auth()->id();
        $access = new LeaveReviewAccess($db, $org, $actor);
        $requestId = RecordQuery::positiveId($this->request->getGet('request'));
        $page = $requestId === null ? min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1) : 1;
        $reviewed = $this->request->getGet('view') === 'reviewed';
        $search = $requestId === null ? RecordQuery::search($this->request->getGet('q')) : '';
        $branch = $requestId === null ? RecordQuery::positiveId($this->request->getGet('branch')) : null;
        $branchOptions = array_filter((new OrganizationReadModel($db))->branches($scope), static fn (array $item): bool =>
            $branches === null || in_array((int) $item['id'], $branches, true));
        if ($branch !== null && ! in_array($branch, array_map('intval', array_column($branchOptions, 'id')), true)) {
            return $this->denied();
        }
        $rows = (new LeaveRequestModel($db))->inbox($scope, $branches, $access->reviewBranches(), $actor, $reviewed, ($page - 1) * 25, $requestId, $search, $branch);
        $path = "organization/$companyId/leave";
        $baseUrl = site_url($path);
        $filters = ($search === '' ? [] : ['q' => $search]) + ($branch === null ? [] : ['branch' => $branch]);
        $manager = $branches === null && in_array('leave_manage', $permissions, true);
        $presenter = new LeavePresenter();
        return $this->leavePage($org, $permissions, 'org_leave', $presenter->inbox(array_slice($rows, 0, 25), $reviewed) + [
            'path' => $path, 'reviewed' => $reviewed, 'branchOptions' => $branchOptions, 'branch' => $branch, 'search' => $search,
            'pager' => ['page' => $page, 'more' => count($rows) > 25, 'filters' => $filters + ['view' => $reviewed ? 'reviewed' : 'pending']],
            'activeFilterCount' => count($filters),
            'focused' => $requestId !== null,
            'pendingUrl' => $baseUrl . ($filters === [] ? '' : '?' . http_build_query($filters)),
            'reviewedUrl' => $baseUrl . '?' . http_build_query(['view' => 'reviewed'] + $filters),
            'resetUrl' => $baseUrl . ($reviewed ? '?view=reviewed' : ''),
            'returnFilters' => array_map('strval', $filters + ['page' => $page]),
            'pageTitle' => 'Leave approvals',
            'pageDescription' => 'Review leave requests and cancellations, and find past decisions.',
            'primaryRecordAction' => ['label' => 'Holiday calendar', 'href' => "$baseUrl/holidays", 'icon' => 'calendar', 'quiet' => true],
            'secondaryRecordActions' => $manager ? [
                ['label' => 'Leave types and balances', 'href' => "$baseUrl/setup", 'icon' => 'list'],
                ['label' => 'Reviewer assignments', 'href' => "$baseUrl/routing", 'icon' => 'people'],
            ] : [],
        ]);
    }

    public function decide(int $companyId)
    {
        try {
            [$org, $scope] = $this->authorize($companyId, 'leave');
        } catch (DomainException) {
            return $this->denied();
        }
        $search = RecordQuery::search($this->request->getPost('q'));
        $branch = RecordQuery::positiveId($this->request->getPost('branch'));
        $page = min(100000, RecordQuery::positiveId($this->request->getPost('page')) ?? 1);
        $filters = ($search === '' ? [] : ['q' => $search]) + ($branch === null ? [] : ['branch' => $branch]) + ($page === 1 ? [] : ['page' => $page]);
        $url = site_url("organization/$companyId/leave") . ($filters === [] ? '' : '?' . http_build_query($filters));
        return $this->leaveChange($url, function () use ($org, $scope): string {
            (new LeaveWorkflow(db_connect()))->review(
                $org, $scope, (int) auth()->id(), $this->number('leave_id') ?? 0, $this->input('expected_status'),
                $this->input('decision'), $this->input('reason'), new DateTimeImmutable(),
            );
            return 'Leave decision recorded.';
        });
    }
}
