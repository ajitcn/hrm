<?php

namespace App\Modules\Planner\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceRegister;
use App\Modules\Duties\Models\FieldDutyModel;
use App\Modules\Duties\Services\FieldDutyPresenter;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Planner\Models\PlannerReadModel;
use App\Modules\Planner\Services\PlannerPresenter;
use App\Modules\Planner\Services\WorkforceAvailability;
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
            ($query['view'] ?? '') === 'month' ? 'month' : 'week',
        );
        $activeBranches = array_map('intval', array_column($data['plannerBranches'], 'id'));
        $selectedBranch = $data['plannerBranch'];
        if ($selectedBranch !== 0 && ! in_array($selectedBranch, $activeBranches, true)) {
            return $this->denied();
        }
        $date = $data['plannerDate'];
        $department = $query['department'] ?? '';
        if (! is_string($department) || ($department !== '' && $department !== 'none' && ! RecordQuery::positiveId($department))) {
            return $this->denied();
        }
        $visible = $selectedBranch === 0 ? $activeBranches : [$selectedBranch];
        $period = $data['period'];
        $attendanceIds = $dutyIds = $dutyDates = [];
        try {
            [, , , $attendanceBranches] = $this->authorize($id, 'attendance');
            $attendanceIds = array_intersect($visible, $attendanceBranches ?? $visible);
        } catch (DomainException) {
            // Planner-only users can still see shift coverage.
        }
        try {
            [, , , $dutyBranches] = $this->authorize($id, 'duties');
            $dutyIds = array_values(array_intersect($activeBranches, $dutyBranches ?? $activeBranches));
            $dutyDates = (new FieldDutyModel($db))->plannerDates($scope, $dutyIds, $period['from'], $period['to']);
        } catch (DomainException) {
            // Field duties have an independent branch scope.
        }
        $locations = array_intersect_key(array_column($data['plannerBranches'], null, 'id'), array_flip($attendanceIds));
        $rows = (new AttendanceRegister($db))->rows($scope, $locations, $period, new DateTimeImmutable());
        $data['limitedCoverage'] = array_diff($visible, $attendanceIds) !== [] || array_diff($visible, $dutyIds) !== [];
        $data += (new WorkforceAvailability())->build($data, $department, $rows, $dutyDates);
        if ($department !== '' && ! isset($data['departments'][$department])) {
            // A branch switch may leave the previously selected department empty.
            $data['departments'][$department] = 'No matching department';
        }
        $data['attendanceVisible'] = $attendanceIds !== [];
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

        if ($dutyIds !== []) {
            $duties = (new FieldDutyModel($db))->onDate($scope, $dutyIds, $date, $selectedBranch);
            $day['dutyCollection'] = (new FieldDutyPresenter())->collection(
                "organization/$id/duties", $duties, count($duties), 'Field duties on this date',
            );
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

        unset($data['plannerEmployees'], $data['people'], $data['groups'], $data['calendar']);
        return $this->page($data + $day);
    }
}
