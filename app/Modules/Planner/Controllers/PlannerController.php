<?php

namespace App\Modules\Planner\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Duties\Models\FieldDutyModel;
use App\Modules\Duties\Services\FieldDutyPresenter;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Planner\Models\PlannerReadModel;
use App\Modules\Planner\Services\PlannerPresenter;
use App\Modules\Work\Models\WorkTaskModel;
use App\Modules\Work\Services\WorkPresenter;
use DateTimeImmutable;
use DomainException;

final class PlannerController extends OrganizationController
{
    public function index(int $id)
    {
        try {
            [$org, $scope, $permissions, $branchIds] = $this->authorize($id, 'planner');
        } catch (DomainException) {
            return $this->denied();
        }

        $query = $this->request->getGet();
        $branch = $query['branch'] ?? null;
        if (! in_array($branch, [null, '', '0', 0], true) && RecordQuery::positiveId($branch) === null) {
            return $this->denied();
        }
        $section = 'planner';
        $db = db_connect();
        $data = compact('org', 'section', 'permissions');
        $data += (new PlannerReadModel($db))->forOrganization(
            $scope,
            $org,
            $query['date'] ?? null,
            $branch,
            $branchIds,
        );
        $activeBranches = array_map('intval', array_column($data['plannerBranches'], 'id'));
        $selectedBranch = $data['plannerBranch'];
        if ($selectedBranch !== 0 && ! in_array($selectedBranch, $activeBranches, true)) {
            return $this->denied();
        }
        $date = $data['plannerDate'];
        $day = (new PlannerPresenter())->day("organization/$id/planner", $data, $query, $org['timezone']);

        try {
            [, , , $taskBranches] = $this->authorizeAction($id, 'tasks', 'view');
            $visible = $selectedBranch === 0 ? $activeBranches : [$selectedBranch];
            $visible = array_values(array_intersect($visible, $taskBranches ?? $activeBranches));
            $due = (new WorkTaskModel($db))->dueOn($scope, $visible, $date);
            $day['taskCollection'] = (new WorkPresenter())->planner($due, "organization/$id/tasks", new DateTimeImmutable());
        } catch (DomainException) {
            // The schedule remains available with a planner-only grant.
        }

        try {
            [, , , $dutyBranches] = $this->authorize($id, 'duties');
            $visible = array_values(array_intersect($activeBranches, $dutyBranches ?? $activeBranches));
            $duties = (new FieldDutyModel($db))->onDate($scope, $visible, $date, $selectedBranch);
            $day['dutyCollection'] = (new FieldDutyPresenter())->collection(
                "organization/$id/duties", $duties, count($duties), 'Field duties on this date',
            );
        } catch (DomainException) {
            // Duties are authorized independently from the schedule.
        }

        try {
            [, , , $rosterBranches] = $this->authorizeAction($id, 'roster', 'view');
            if ($selectedBranch === 0 || $rosterBranches === null || in_array($selectedBranch, $rosterBranches, true)) {
                $day['primaryRecordAction'] = [
                    'label' => 'Open shift roster', 'icon' => 'calendar',
                    'href' => site_url("organization/$id/planner/roster") . '?' . http_build_query(['date' => $date, 'branch' => $selectedBranch]),
                ];
            }
        } catch (DomainException) {
            // A planner grant alone does not grant a link to the roster.
        }

        unset($data['plannerEmployees']);
        return $this->page($data + $day);
    }
}
