<?php

namespace App\Modules\Organizations\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Models\AccessAuditModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\AccessAuditPresenter;
use App\Modules\Organizations\Services\ChangeReasonHistory;
use DateTimeZone;
use DomainException;

final class AccessAuditController extends OrganizationController
{
    public function index(int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->authorize($id, ['audit', 'change_history']);
        } catch (DomainException) {
            return $this->denied();
        }

        $access = AdminAccess::organizationAccess((int) auth()->id(), $org);
        $canViewAccessHistory = in_array('audit', $access['company'], true);
        $changes = $this->request->getGet('view') === 'changes' || ! $canViewAccessHistory;
        $branchesInScope = AdminAccess::branchesFor($access, ['audit', 'change_history']);
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $db = db_connect();
        $branches = array_column((new OrganizationReadModel($db))->branches($scope, $branchesInScope), 'name', 'id');
        natcasesort($branches);
        $zone = new DateTimeZone($org['timezone']);
        $presenter = new AccessAuditPresenter();
        $history = new ChangeReasonHistory();
        $areas = $changes ? $history->areas($access, $branchesInScope) : null;
        $canFilterCompanyWide = $branchesInScope === null;
        $selection = $presenter->filters($this->request->getGet() ?? [], $branches, $zone, $areas, $canFilterCompanyWide);
        $filters = $selection['filters'];
        $filterError = $selection['error'];
        $model = new AccessAuditModel($db);
        $events = [];
        if ($filterError === null) {
            $events = $changes
                ? $model->changeReasons($scope, $page, array_intersect_key($areas, array_flip($selection['actions'])), $selection['criteria'])
                : $model->accessHistory($scope, $page, $selection['actions'], $selection['criteria']);
        }
        $directory = $changes ? $history->directory($events, $filters, $areas, $zone, $page) : $presenter->directory($events, $filters, $zone, $page);
        $section = 'audit';
        $path = "organization/$id/audit";
        $baseUrl = site_url($path);
        $historyTabs = $canViewAccessHistory ? [
            ['label' => 'Access history', 'href' => $baseUrl, 'current' => ! $changes],
            ['label' => 'Change reasons', 'href' => $baseUrl . '?view=changes', 'current' => $changes],
        ] : [];

        return $this->page(compact('org', 'section', 'permissions', 'branches', 'filters', 'filterError',
            'path', 'changes', 'historyTabs', 'canFilterCompanyWide') + [
            'pageTitle' => $changes ? 'Change reasons' : 'Access history',
            'pageDescription' => $changes ? 'Review the reasons recorded when changes were made.' : 'Review invitations, role changes, access grants, and private record views.',
        ] + $directory);
    }
}
