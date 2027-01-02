<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeDirectoryModel;
use App\Modules\Employees\Services\EmployeeActionsPresenter;
use App\Modules\Employees\Services\EmployeeBulkActions;
use App\Modules\Employees\Services\EmployeeBulkDirectory;
use App\Modules\Employees\Services\EmployeeDirectoryPresenter;
use App\Modules\Employees\Services\EmployeeManagement;
use App\Modules\Employees\Services\EmployeeOnboardingSalary;
use App\Modules\Employees\Services\EmployeePhoto;
use App\Modules\Leave\Services\EmployeeLeaveProfilePresenter;
use App\Modules\Leave\Services\OpeningLeave;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

final class EmployeeDetailsController extends EmployeeRecordController
{
    public function index(int $companyId, int $id, string $kind = '')
    {
        $isDraft = $kind === 'onboarding';
        try {
            [
                'org' => $org,
                'scope' => $scope,
                'permissions' => $permissions,
                'employee' => $authorizedEmployee,
                'employeeBranches' => $employeeBranches,
            ] = $this->record($companyId, $id, AdminAccess::EMPLOYEE_VIEW, onboarding: $isDraft);
        } catch (DomainException) {
            return $this->denied();
        }

        $directoryPath = "organization/$companyId/employees";
        $path = $this->path($companyId, $id, $isDraft);
        $fullAdministration = in_array('employees', $permissions, true);
        $currency = $fullAdministration && in_array('payroll_inputs', $permissions, true) ? $org['currency'] : null;
        $data = $this->directoryData($org, $scope, $permissions, $employeeBranches)
            + (new EmployeeDirectoryModel())->detailsFor(
                $authorizedEmployee, $isDraft, $currency, $fullAdministration && in_array('employee_documents', $permissions, true),
                (new \DateTimeImmutable('now', new \DateTimeZone($org['timezone'])))->format('Y-m-d'),
            );
        if (! $isDraft && $fullAdministration && $authorizedEmployee['active']) {
            $data['lastLockedMonth'] = (new PayrollFinalEmployeeModel())->lastLockedMonth($authorizedEmployee);
        }
        $page = (new EmployeeDirectoryPresenter())->prepare($data, $directoryPath, record: compact('id', 'isDraft', 'path'));
        $employee = $page['directory'][0] ?? null;
        if ($employee === null) {
            return $this->denied();
        }
        $leaveBranches = AdminAccess::branchesFor(AdminAccess::organizationAccess((int) auth()->id(), $org), 'leave');
        if ($leaveBranches === null || in_array((int) $authorizedEmployee['branch_id'], $leaveBranches, true)) {
            $timezones = array_column($data['branches'], 'timezone', 'id');
            $canManageBalances = OpeningLeave::canManage($permissions);
            $balancesUrl = ! $isDraft && $authorizedEmployee['active'] && $canManageBalances
                ? site_url("organization/$companyId/leave/setup") : null;
            $employee['leaveProfile'] = (new EmployeeLeaveProfilePresenter(db_connect()))->prepare(
                $authorizedEmployee, $isDraft, $timezones[$authorizedEmployee['branch_id']] ?? $org['timezone'], $balancesUrl,
            );
        }
        $hasPhoto = (new EmployeePhoto(db_connect()))->visible($authorizedEmployee, $isDraft);
        $actionGroups = (new EmployeeActionsPresenter())->groups($employee, $page, "organization/$companyId");
        $editAction = $page['canUpdateEmployee'] ? array_shift($actionGroups['Employee record']) : null;
        if ($isDraft && $editAction !== null && ! empty($employee['leaveProfile']['canSetDays']) && OpeningLeave::canManage($permissions)) {
            $employee['leaveProfile']['action'] = [
                'label' => 'Edit opening leave', 'onboardingStep' => 'attendance', 'quiet' => true, 'compact' => true,
            ] + $editAction;
        }
        if (! $isDraft && $fullAdministration) {
            if (in_array('attendance', $permissions, true)) {
                $actionGroups['Attendance'][] = ['label' => 'Attendance register', 'icon' => 'calendar',
                    'href' => site_url("organization/$companyId/attendance/register") . "?employee=$id"];
            }
            if (! empty($employee['leaveProfile']['action'])) {
                $actionGroups['Attendance'][] = $employee['leaveProfile']['action'];
            }
            if (! empty($authorizedEmployee['user_id']) && in_array('users', $permissions, true)) {
                $search = $employee['employee']['employee_number'] ?: $authorizedEmployee['name'];
                $actionGroups['Account setup'][] = ['label' => 'Manage login access', 'icon' => 'key',
                    'href' => site_url("$directoryPath/access-holders") . '?' . http_build_query(['q' => $search])];
            }
        }
        $quick = null;
        $staffLeave = null;
        if ($employee['canQuickEdit'] && $authorizedEmployee['user_id'] && isset($employee['leaveProfile'])
            && array_intersect(['leave_manage', 'employee_leave_manage'], $permissions)) {
            $zone = new \DateTimeZone($timezones[$authorizedEmployee['branch_id']] ?? $org['timezone']);
            $today = (new \DateTimeImmutable('today', $zone))->format('Y-m-d');
            $staffLeave = ['types' => (new \App\Modules\Leave\Services\LeaveEligibility(db_connect()))->types(
                $authorizedEmployee + ['timezone' => $zone->getName()], $today),
                'today' => $today, 'portions' => \App\Modules\Leave\Services\LeaveSchedule::PORTIONS,
                'path' => "$directoryPath/$id/request-leave", 'key' => bin2hex(random_bytes(16))];
            if ($staffLeave['types']) {
                $actionGroups['Attendance'][] = ['label' => 'Request leave', 'editor' => true, 'href' => '#staff-leave', 'icon' => 'calendar'];
            }
        }
        $neighbors = $employee['jobLinks'] = [];
        if ($employee['canQuickEdit']) {
            $allowed = AdminAccess::branchesFor(AdminAccess::organizationAccess((int) auth()->id(), $org), 'employees');
            $quick = (new EmployeeBulkDirectory())->options($scope, $permissions, $allowed, $authorizedEmployee);
            $quick['form'] = ['operation' => isset($quick['operations']['branch']) ? 'branch' : array_key_first($quick['operations']),
                'target' => null, 'date' => '', 'reason' => ''];
            $quick['path'] = "$directoryPath/bulk/preview";
            $quick['fields'] = ['employee_ids[]' => (string) $id, 'profile' => '1', 'job_version' => EmployeeBulkActions::jobVersion($authorizedEmployee)];
            foreach (['Home branch' => 'branch', 'Department' => 'department', 'Designation' => 'designation', 'Reporting manager' => 'manager',
                'Shift' => 'shift', 'Weekly off' => 'weekly_off'] as $caption => $field) {
                if (isset($quick['operations'][$field])) {
                    $employee['jobLinks'][$caption] = $field;
                }
            }
        }
        if (! $isDraft && $fullAdministration) {
            $people = (new \App\Modules\Employees\Models\EmployeeModel())->activeReportingRoster($scope,
                AdminAccess::branchesFor(AdminAccess::organizationAccess((int) auth()->id(), $org), 'employees'));
            $index = array_search($id, array_map('intval', array_column($people, 'id')), true);
            if ($index !== false) {
                foreach (['Previous' => $index - 1, 'Next' => $index + 1] as $label => $position) {
                    if (isset($people[$position])) {
                        $neighbors[] = ['label' => $label, 'name' => $people[$position]['name'],
                            'href' => site_url("$directoryPath/" . $people[$position]['id'])];
                    }
                }
            }
        }
        $startingSalaryEditor = null;
        if ($isDraft && $page['formData']['canEnterSalary']) {
            $startingSalaryEditor = [
                'label' => $employee['startingSalary'] === [] ? 'Add starting salary' : 'Edit starting salary',
                'href' => '#starting-salary', 'icon' => 'deduction', 'editor' => true,
                'version' => EmployeeOnboardingSalary::version($data['startingSalary'] ?? null),
            ];
            array_unshift($actionGroups['Payroll'], $startingSalaryEditor);
        }
        if (isset($actionGroups['Payroll'][0]) && ($startingSalaryEditor !== null || ! $isDraft)) {
            $employee['salaryAction'] = $actionGroups['Payroll'][0] + ['quiet' => true, 'compact' => true];
        }
        $actionGroups = array_filter($actionGroups);
        $setupEditors = [];
        if ($isDraft && $fullAdministration) {
            $setupEditors[] = ['id' => 'complete-setup', 'title' => 'Complete setup without login', 'destination' => ''];
            foreach ($actionGroups as $links) {
                foreach ($links as $link) {
                    if (isset($link['destination'])) {
                        $setupEditors[] = [
                            'id' => substr($link['href'], 1), 'title' => $link['label'],
                            'destination' => $link['destination'],
                        ];
                    }
                }
            }
        }
        $invitation = session()->getFlashdata('employee_record_invitation');
        $invitationCode = ($invitation['path'] ?? null) === $path ? $invitation['code'] : null;

        return $this->employeePage([
            'org' => $org,
            'permissions' => $permissions,
            'pageTitle' => $employee['employee']['name'],
            'pageDescription' => '',
            'primaryRecordAction' => ['label' => 'Employee directory', 'href' => site_url($directoryPath), 'quiet' => true],
            'record' => $employee,
            'neighbors' => $neighbors,
            'staffLeave' => $staffLeave,
            'formData' => $page['formData'],
            'actionGroups' => $actionGroups,
            'startingSalaryEditor' => $startingSalaryEditor,
            'editAction' => $editAction, 'quick' => $quick,
            'invitationCode' => $invitationCode,
            'canCompleteSetup' => $isDraft && $fullAdministration,
            'setupEditors' => $setupEditors,
            'canCancelInvitation' => $employee['pending'] && $page['canInvite'],
            'cancelAction' => $isDraft ? 'cancel-invitation' : 'cancel-login',
            'photoUrl' => $hasPhoto ? site_url($path . '/photo/image') : base_url(EmployeePhoto::DEFAULT_IMAGE),
            'hasPhoto' => $hasPhoto,
        ], 'employee_details');
    }

    public function save(int $companyId, int $id, string $kind = '')
    {
        $isDraft = $kind === 'onboarding';
        try {
            ['org' => $org, 'scope' => $scope, 'permissions' => $permissions, 'employeeBranches' => $employeeBranches]
                = $this->record($companyId, $id, AdminAccess::EMPLOYEE_VIEW, onboarding: $isDraft);
        } catch (DomainException) {
            return $this->denied();
        }

        $path = $this->path($companyId, $id, $isDraft);
        $redirect = redirect()->to(site_url($path));
        $input = $this->request->getPost();
        $actions = $isDraft ? ['edit-draft', 'schedule-draft', 'invite', 'cancel-invitation', 'starting-salary', 'complete-setup']
            : ['', 'schedule', 'salary-details', 'deduction-plan', 'cancel-deduction', 'invite-login', 'cancel-login'];
        if (! in_array($input['action'] ?? '', $actions, true)) {
            return $redirect->with('admin_error', 'Select an action for this employee.');
        }

        // Bind the write to the employee authorized by the route.
        unset($input['id'], $input['draft_id']);
        $idField = $isDraft && ($input['action'] ?? '') !== 'schedule-draft' ? 'draft_id' : 'id';
        $input[$idField] = (string) $id;
        try {
            $db = db_connect();
            $actor = (int) auth()->id();
            if (($input['action'] ?? '') === 'complete-setup') {
                $actions = new EmployeeActionsPresenter();
                $destination = $actions->setupDestination($input['destination'] ?? '', $permissions);
                $employeeId = (new Administration($db))->completeWithoutLogin($actor, $scope, $id);
                $next = $actions->sectionPath("organization/$companyId", $employeeId, $destination);
                return redirect()->to(site_url($next))
                    ->with('admin_notice', 'Full employee record ready. No sign-in access was granted.');
            }
            $access = AdminAccess::organizationAccess($actor, $org);
            $result = (new EmployeeManagement($db, $input, $employeeBranches, $access))->save(new Administration($db), $actor, $scope, $permissions);
            if (isset($result['invite_code'])) {
                session()->setFlashdata('employee_record_invitation', ['path' => $path, 'code' => $result['invite_code']]);
            }
            return $redirect->with('admin_notice', $result['message']);
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Employee detail save failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to save. Reload the employee record and try again.');
        }
    }

    private function path(int $companyId, int $id, bool $isDraft): string
    {
        return "organization/$companyId/employees/" . ($isDraft ? 'onboarding/' : '') . $id;
    }
}
