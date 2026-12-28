<?php

namespace App\Modules\Leave\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Leave\Services\LeavePresenter;
use App\Modules\Leave\Services\LeaveRouting;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DomainException;

final class LeaveRoutingController extends LeaveController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions] = $this->authorizeManagement($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $actor = (int) auth()->id();
        $grants = (new OrganizationReadModel($db))->grants($scope)->where('g.revoked_at', null)->orderBy('email')->get()->getResultArray();
        $accounts = array_column($grants, 'email', 'user_id');
        $routing = new LeaveRouting($db);
        $presenter = new LeavePresenter();
        $options = [];
        $queue = [];
        $rows = [];
        $total = 0;
        $search = RecordQuery::search($this->request->getGet('q'));
        foreach ((new LeaveRequestModel($db))->routedPending($scope) as $request) {
            if ((int) $request['employee_account'] === $actor) {
                continue;
            }
            $total++;
            $assigned = $routing->assigned($request, $request['status'] === 'cancel_pending');
            $reviewer = $accounts[$assigned] ?? "Account $assigned";
            if ($search !== '' && mb_stripos($request['employee_name'] . ' ' . $request['type_name'] . ' ' . $reviewer, $search) === false) {
                continue;
            }
            $branches = [(int) $request['branch_id'], (int) $request['current_branch_id']];
            $key = implode(':', $branches);
            $options[$key] ??= $routing->reviewerOptions($org, $grants, array_unique($branches));
            $item = $presenter->request($request, '');
            $eligible = array_diff_key($options[$key], array_fill_keys([
                $actor, (int) $request['employee_account'], (int) $request['route_primary'], (int) $request['route_secondary'],
            ], true));
            $editorId = 'reassign-leave-' . $item['id'];
            if ($eligible !== []) {
                $queue[] = $item + ['assigned' => $assigned, 'reviewer' => $reviewer, 'options' => $eligible, 'editorId' => $editorId];
            }
            $rows[] = [
                'name' => $item['employee_name'],
                'cells' => [
                    $item['type_name'], $item['rangeLabel'], ['badge' => $item['statusLabel'], 'tone' => 'warning'],
                    $eligible === [] ? $reviewer . "\nNo replacement available" : $reviewer,
                    $item['escalationDeadline'] ?? '',
                ],
                'actions' => $eligible === [] ? [] : [[
                    'label' => 'Reassign reviewer', 'href' => '#' . $editorId, 'editor' => true, 'quiet' => true, 'compact' => true,
                    'ariaLabel' => 'Reassign reviewer for ' . $item['employee_name'],
                ]],
            ];
        }
        $path = "organization/$companyId/leave/routing";
        return $this->leavePage($org, $permissions, 'org_leave_routing', [
            'path' => $path, 'queue' => $queue, 'search' => $search,
            'searchForm' => ['path' => $path, 'q' => $search, 'label' => 'Search employee, leave type or reviewer',
                'resetUrl' => site_url($path), 'activeCount' => $search === '' ? 0 : 1],
            'collection' => [
                'key' => 'leave-reviewers', 'heading' => 'Pending reviewer assignments', 'nameColumn' => 'Employee',
                'responsiveRows' => true,
                'columns' => ['Leave type', 'Dates', 'Status', 'Current reviewer', 'Escalates at'], 'rows' => $rows,
                'meta' => RecordQuery::countLabel(count($rows), $total, 'request', 'requests'),
                'empty' => $total === 0 ? 'There are no pending routed requests.' : 'No requests match this filter.',
                'readOnly' => $queue === [],
            ],
        ]);
    }

    public function save(int $companyId)
    {
        try {
            [$org, $scope] = $this->authorizeManagement($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $search = RecordQuery::search($this->request->getPost('return_q'));
        $url = site_url("organization/$companyId/leave/routing") . ($search === '' ? '' : '?' . http_build_query(['q' => $search]));
        return $this->leaveChange($url, function () use ($org, $scope): string {
            (new LeaveRouting(db_connect()))->reassign($org, $scope, (int) auth()->id(), $this->number('leave_id') ?? 0,
                $this->number('assigned') ?? 0, $this->number('reviewer_id') ?? 0, $this->input('reason'));
            return 'Reviewer reassigned.';
        });
    }
}
