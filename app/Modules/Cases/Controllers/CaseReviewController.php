<?php

namespace App\Modules\Cases\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Cases\Models\CaseStaffModel;
use App\Modules\Cases\Models\ConfidentialCaseModel;
use App\Modules\Cases\Services\CasePresenter;
use App\Modules\Cases\Services\CaseRecords;
use App\Modules\Cases\Services\CaseUnavailable;
use App\Modules\Cases\Services\CaseWorkflow;
use DomainException;

final class CaseReviewController extends CaseController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions] = $this->authorize($companyId, 'overview');
            $staff = new CaseStaffModel(db_connect());
            $actor = (int) auth()->id();
            $canRoute = in_array('case_intake', $permissions, true) && $staff->eligible($scope, 'case_intake', $actor) !== [];
            $reviewGrants = in_array('case_review', $permissions, true) ? $staff->eligible($scope, 'case_review', $actor) : [];
            $canReview = $reviewGrants !== [];
            $sharedGrants = $canReview ? $staff->eligible($scope, 'case_review', $actor, true) : [];
            if (! $canRoute && ! $canReview) {
                return $this->denied();
            }
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/cases";
        $url = site_url($path);
        $queues = [];
        if ($sharedGrants !== []) {
            $queues['shared'] = ['url' => $url, 'label' => 'Shared queue', 'audience' => 'shared'];
        }
        if ($canReview) {
            $queues['assigned'] = ['url' => $url . '?view=assigned', 'label' => 'Assigned to me', 'audience' => 'review'];
        }
        if ($canRoute) {
            $queues['routing'] = ['url' => $url . '?view=routing', 'label' => 'Legacy case routing', 'audience' => 'routing'];
        }
        $requestedQueue = $this->request->getGet('view');
        $current = is_string($requestedQueue) && isset($queues[$requestedQueue]) ? $requestedQueue : array_key_first($queues);
        $audience = $queues[$current]['audience'];
        $reviewBranches = array_column($audience === 'shared' ? $sharedGrants : $reviewGrants, 'branch_id');
        $rows = (new ConfidentialCaseModel())->inbox($scope, $audience, $actor, $reviewBranches);
        $reviewers = $audience === 'routing' ? (new CaseRecords(db_connect()))->reviewerLabelsByBranch($scope) : [];
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), array_values(CaseWorkflow::STATUSES));
        $tabs = [];
        if (count($queues) > 1) {
            foreach ($queues as $key => $queue) {
                $tabs[] = $queue + ['current' => $key === $current];
            }
        }
        $data = (new CasePresenter())->inbox($rows, $path, $audience, $filters, $reviewers) + compact('org', 'permissions') + [
            'tabs' => $tabs,
        ];
        $this->response->setHeader('Cache-Control', 'private, no-store');
        return $this->staffPage($data, 'Confidential cases', 'staff_inbox');
    }

    public function detail(int $companyId, int $id)
    {
        try {
            $workspace = $this->staffContext($companyId, 'case_review');
        } catch (DomainException) {
            return $this->denied();
        }
        try {
            $data = (new CaseRecords(db_connect()))->detail($workspace['scope'], $id, (int) auth()->id(), 'review');
        } catch (CaseUnavailable) {
            return $this->missing();
        } catch (DomainException) {
            return $this->temporarilyUnavailable();
        }
        $inboxPath = "organization/$companyId/cases";
        $path = "$inboxPath/$id";
        $inboxUrl = site_url($inboxPath) . ($data['case']['review_mode'] === ConfidentialCaseModel::REVIEW_ASSIGNED ? '?view=assigned' : '');
        $presenter = new CasePresenter();
        $detail = $presenter->detail($data, 'review', $path);
        $this->response->setHeader('Cache-Control', 'private, no-store');
        return $this->staffPage(
            $workspace + $detail + $presenter->reviewPageActions($detail, $inboxUrl) + ['path' => $path, 'reviewerLayout' => true],
            "Confidential case #$id", 'case_detail',
        );
    }

    public function save(int $companyId, int $id)
    {
        try {
            $workspace = $this->staffContext($companyId, 'case_review');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->caseWrite("organization/$companyId/cases/$id", function () use ($workspace, $id): void {
            (new CaseWorkflow(db_connect()))->transition($workspace['scope'], $id, (int) auth()->id(), 'review', $this->number('revision') ?? 0,
                $this->input('action'), $this->input('note'));
        }, 'Case updated.');
    }
}
