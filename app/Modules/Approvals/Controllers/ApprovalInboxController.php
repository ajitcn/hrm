<?php

namespace App\Modules\Approvals\Controllers;

use App\Modules\Approvals\Models\ApprovalInboxModel;
use App\Modules\Approvals\Services\ApprovalInboxPresenter;
use App\Modules\Approvals\Services\ApprovalReviewScope;
use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use App\Modules\Attendance\Services\AttendanceCorrectionPresenter;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Approvals\Services\InboxDecisions;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Access\Services\ModuleActionAccess;
use DateTimeZone;
use DomainException;

final class ApprovalInboxController extends OrganizationController
{
    public function index(int $companyId)
    {
        return $this->inbox($companyId, false);
    }

    public function decide(int $companyId)
    {
        return $this->inbox($companyId, true);
    }

    private function inbox(int $companyId, bool $write)
    {
        try {
            [$org, $scope, $permissions] = $this->authorize($companyId, 'overview');
            $db = db_connect();
            $actor = (int) auth()->id();
            $sources = (new ApprovalReviewScope($db))->forOrganization($org, $actor);
            if ($sources === []) {
                return $this->denied();
            }
        } catch (DomainException) {
            return $this->denied();
        }

        $path = "organization/$companyId/approvals";
        $presenter = new ApprovalInboxPresenter(new DateTimeZone($org['timezone']), array_keys($sources), $path, $companyId);
        $input = $write ? $this->request->getPost() : $this->request->getGet();
        $filters = $presenter->filters($input);
        $page = $presenter->pageNumber($input['page'] ?? null);
        $inbox = new ApprovalInboxModel($db);
        $rows = $inbox->pending($scope, $sources, $actor, $filters, $page);
        $access = AdminAccess::organizationAccess($actor, $org);
        $timesheetBranches = AdminAccess::branchesFor($access, ModuleActionAccess::permissions('timesheets', 'review'));
        $decisions = new InboxDecisions($db);
        $choices = $decisions->choices($rows, $timesheetBranches);
        $fields = array_intersect_key($filters, array_flip(['q', 'type', 'from', 'to'])) + ['page' => (string) $page];
        if ($write) {
            $redirect = redirect()->to(site_url($path) . '?' . http_build_query(array_filter($fields, 'strlen')));
            try {
                $decisions->decide($org, $scope, $actor, $permissions, $sources, $timesheetBranches, $choices, $input);
                return $redirect->with('admin_notice', 'Review saved.');
            } catch (DomainException $error) {
                return $redirect->with('admin_error', $error->getMessage());
            }
        }
        $reviewHistory = [];
        if (isset($sources['leave'])) {
            $reviewHistory['Reviewed leave'] = site_url("organization/$companyId/leave") . '?view=reviewed';
        }
        if (isset($sources['correction'])) {
            $reviewHistory['Reviewed corrections'] = site_url("organization/$companyId/attendance/corrections") . '?view=reviewed';
        }
        $approvalSettingsUrl = array_diff(['leave', 'leave_manage'], $access['company']) === []
            ? site_url("organization/$companyId/leave/rules") . '?kind=routing' : null;
        $counts = $inbox->pendingCounts($scope, $sources, $actor);
        $correctionAccess = $sources['correction'] ?? [];
        $ownIds = [];
        foreach (array_slice($rows, 0, 25) as $index => $row) {
            if ($row['kind'] !== 'correction') {
                continue;
            }
            $id = (int) $row['request_id'];
            if ($row['status'] === 'tracking') {
                $rows[$index]['blockedReason'] = $correctionAccess['blocked'][$id] ?? 'Another reviewer is required.';
            } elseif (in_array($id, $correctionAccess['ownReviewIds'] ?? [], true)) {
                $ownIds[$id] = $index;
            }
        }
        $correctionEditors = [];
        if ($ownIds !== []) {
            $corrections = new AttendanceCorrectionPresenter();
            $requests = [];
            // Reuse the attendance review scope and load details only for this page.
            $queue = (new AttendanceCorrectionModel($db))->queue(
                $scope, $correctionAccess['branches'], $correctionAccess['reviewBranches'], $actor, 0,
                selfCorrectionBranches: $correctionAccess['selfCorrectionBranches'], ownReviewIds: array_keys($ownIds),
            );
            foreach ($queue as $request) {
                $rows[$ownIds[(int) $request['id']]]['ownEditor'] = true;
                $requests[] = $corrections->request($request);
            }
            $correctionEditors = [
                'editors' => $corrections->reviewDirectory($requests, false, $actor)['editors'],
                'reviewed' => false, 'path' => "organization/$companyId/attendance/corrections",
                'page' => $page, 'search' => $filters['q'], 'requestType' => '',
                'returnFields' => ['from_inbox' => '1', 'type' => $filters['type'], 'from' => $filters['from'], 'to' => $filters['to']],
            ];
        }
        return $this->page(compact('org', 'permissions', 'choices', 'approvalSettingsUrl', 'reviewHistory', 'fields', 'path') + $presenter->directory($rows, $filters, $page, $counts) + [
            'correctionEditors' => $correctionEditors,
            'section' => 'approvals', 'pageTitle' => 'Approvals',
            'pageDescription' => 'Open a request to review its details and record a decision.',
            'featureView' => 'App\Modules\Approvals\Views\request_collection',
        ]);
    }
}
