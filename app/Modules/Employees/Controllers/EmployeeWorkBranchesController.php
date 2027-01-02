<?php

namespace App\Modules\Employees\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeWorkBranchModel;
use App\Modules\Employees\Services\EmployeeWorkBranches;
use App\Modules\Employees\Services\WorkBranchPresenter;
use App\Modules\Organizations\Models\AccessAuditModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeWorkBranchesController extends EmployeeRecordController
{
    public function index(int $companyId, int $employeeId, string $type = 'employee')
    {
        $draft = $type === 'onboarding';
        try {
            $data = $this->record($companyId, $employeeId, onboarding: $draft);
        } catch (DomainException) {
            return $this->denied();
        }
        $employee = $data['employee'];
        $branches = array_column((new OrganizationReadModel())->branches($data['scope']), null, 'id');
        $homeId = (int) $employee['branch_id'];
        $home = $branches[$homeId] ?? null;
        $homeZone = $home['timezone'] ?? $data['org']['timezone'];
        $today = (new DateTimeImmutable('today', new DateTimeZone($homeZone)))->format('Y-m-d');
        $scope = $data['employeeBranches'];
        $availableBranches = array_filter($branches, static fn (array $branch): bool => $branch['archived_at'] === null
            && (int) $branch['id'] !== $homeId && ($scope === null || in_array((int) $branch['id'], $scope, true)));
        $assignments = (new EmployeeWorkBranchModel())->history($employee, $draft, $scope);
        $reasons = (new AccessAuditModel())->reasonsForSubjects($employee, array_column($assignments, 'id'),
            ['employee_work_branch.assigned', 'employee_work_branch.revoked'], $scope);
        $canManage = $draft || (int) $employee['user_id'] !== (int) auth()->id();
        $url = $this->path($companyId, $employeeId, $draft);
        $canAssign = $canManage && $availableBranches !== [] && $home !== null
            && $home['archived_at'] === null && ($draft || $employee['active']);
        if ($canAssign) {
            $data['primaryRecordAction'] = ['label' => 'Assign work branch', 'href' => '#work-branch-form', 'icon' => 'plus', 'editor' => true];
        }
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), WorkBranchPresenter::STATUSES);
        $presented = (new WorkBranchPresenter())->prepare($assignments, $branches, $url, $today, $filters, $canManage, $reasons);
        $links = [];
        if (! $draft && $canManage && $employee['active'] && $home !== null && $home['archived_at'] === null
            && in_array('attendance_location', $data['permissions'], true)) {
            [, , , $locationBranches] = $this->authorize($companyId, 'attendance_location');
            if ($locationBranches === null || in_array($homeId, $locationBranches, true)) {
                $links[] = ['label' => 'Attendance locations', 'icon' => 'building',
                    'href' => site_url("organization/$companyId/attendance/location/employees/$employeeId")];
            }
        }
        $summary = $this->sectionSummary($data, 'work-branches', $presented['summary'], $draft, [
            'branch' => $home['name'] ?? 'Unassigned',
            'timezone' => $homeZone,
            'links' => $links,
            'note' => match (true) {
                $draft => 'Assigned branches can be selected at Tap In once the employee account is active.',
                ! $employee['active'] => 'An active employee account is required to use work branch assignments.',
                default => 'Additional branches can be selected at Tap In on the assigned dates.',
            },
        ]);
        return $this->employeePage($data + $presented + $summary + compact(
            'availableBranches', 'url', 'canAssign', 'homeZone', 'today',
        ), 'work_branches');
    }

    public function save(int $companyId, int $employeeId, string $type = 'employee')
    {
        $draft = $type === 'onboarding';
        try {
            $data = $this->record($companyId, $employeeId, onboarding: $draft);
        } catch (DomainException) {
            return $this->denied();
        }
        $selected = $this->request->getPost('branch_ids');
        if (is_array($selected)) {
            return $this->employeeChange($this->path($companyId, $employeeId, $draft), fn () => (new EmployeeWorkBranches(db_connect()))->assignMany(
                $data['employee'], $draft, (int) auth()->id(), $selected, $this->input('starts_on'), $this->input('ends_on'),
                $this->input('reason'), $data['employeeBranches'],
            ), 'Work branches updated.');
        }
        return $this->employeeChange($this->path($companyId, $employeeId, $draft), fn () => (new EmployeeWorkBranches(db_connect()))->assign(
            $data['employee'], $draft, (int) auth()->id(), $this->number('revoke'), $this->number('branch_id'),
            $this->input('starts_on'), $this->input('ends_on'), $this->input('reason'), $data['employeeBranches'],
        ), 'Work branch updated.');
    }

    private function path(int $companyId, int $employeeId, bool $draft): string
    {
        return "organization/$companyId/employees/" . ($draft ? "onboarding/$employeeId" : $employeeId) . '/work-branches';
    }
}
