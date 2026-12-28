<?php

namespace App\Modules\Approvals\Controllers;

use App\Modules\Approvals\Models\ApprovalInboxModel;
use App\Modules\Approvals\Services\ApprovalInboxPresenter;
use App\Modules\Approvals\Services\ApprovalReviewScope;
use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use App\Modules\Attendance\Services\AttendanceCorrectionPresenter;
use App\Modules\Organizations\Controllers\OrganizationController;
use DateTimeZone;
use DomainException;

final class ApprovalInboxController extends OrganizationController
{
    public function index(int $companyId)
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
        $filters = $presenter->filters($this->request->getGet());
        $page = $presenter->pageNumber($this->request->getGet('page'));
        $inbox = new ApprovalInboxModel($db);
        $rows = $inbox->pending($scope, $sources, $actor, $filters, $page);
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
        return $this->page(compact('org', 'permissions') + $presenter->directory($rows, $filters, $page, $counts) + [
            'correctionEditors' => $correctionEditors,
            'section' => 'approvals', 'pageTitle' => 'Approvals',
            'pageDescription' => 'Open a request to review its details and record a decision.',
            'featureView' => 'App\Modules\Approvals\Views\request_collection',
        ]);
    }
}
