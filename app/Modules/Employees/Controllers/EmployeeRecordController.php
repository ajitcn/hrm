<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeDirectoryModel;
use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Employees\Services\EmployeeSectionPresenter;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DomainException;

abstract class EmployeeRecordController extends OrganizationController
{
    protected function transferBranches(array $org, ?array $allowed): ?array
    {
        $access = AdminAccess::organizationAccess((int) auth()->id(), $org);
        foreach (['employees', 'branches', 'users'] as $permission) {
            $allowed = AdminAccess::intersectBranches($allowed, AdminAccess::branchesFor($access, $permission));
        }
        return $allowed;
    }

    protected function record(int $companyId, int $employeeId, string $permission = 'employees', bool $onboarding = false): array
    {
        [$org, $scope, $permissions, $employeeBranches] = $this->authorize($companyId, $permission);
        if (! in_array($permission, ['employees', AdminAccess::EMPLOYEE_VIEW], true)) {
            [, , , $administration] = $this->authorize($companyId, 'employees');
            $employeeBranches = AdminAccess::intersectBranches($employeeBranches, $administration);
        }
        $employee = $onboarding
            ? (new EmployeeOnboardingModel())->requirePending($scope, $employeeId, $employeeBranches)
            : (new EmployeeModel())->requireInOrganization($scope, $employeeId, branches: $employeeBranches);
        $permissions = AdminAccess::permissionsForBranch(AdminAccess::organizationAccess((int) auth()->id(), $org), (int) $employee['branch_id']);
        return compact('org', 'scope', 'permissions', 'employee', 'employeeBranches');
    }

    protected function employeePage(array $data, string $featureView)
    {
        $data['pageTitle'] ??= match ($featureView) {
            'documents' => 'Private documents',
            'deduction_drafts' => 'Deduction drafts',
            'employment' => 'Employment history',
            'expiring_documents' => 'Expiring documents',
            'import' => 'Import employees',
            'letters' => 'Employment letters',
            'offboarding' => 'Offboarding',
            'photo' => 'Employee photo',
            'probation_review' => 'Probation review',
            'profile_requests' => 'Profile requests',
            'sensitive_records' => $data['title'],
            'work_branches' => 'Work branches',
            default => null,
        };
        if (isset($data['pageTitle'])) {
            $data['pageDescription'] ??= '';
        }
        return $this->page($data + [
            'section' => 'employees',
            'featureView' => 'App\Modules\Employees\Views\\' . $featureView,
        ]);
    }

    protected function sectionSummary(array $data, string $current, array $metrics = [], bool $draft = false, array $display = []): array
    {
        return (new EmployeeSectionPresenter())->prepare($data, $current, $metrics, $draft, $display);
    }

    protected function directoryData(array $org, array $scope, array $permissions, ?array $employeeBranches = null): array
    {
        $db = db_connect();
        $records = new OrganizationReadModel($db);
        $branches = $records->branches($scope);
        $grants = $records->grants($scope);
        if ($employeeBranches !== null) {
            $branches = array_values(array_filter($branches, static fn (array $row): bool => in_array((int) $row['id'], $employeeBranches, true)));
            $grants->whereIn('g.branch_id', $employeeBranches ?: [0]);
        }
        $data = compact('org', 'permissions') + [
            'actorId' => (int) auth()->id(),
            'branches' => $branches,
            'grants' => $grants->get()->getResultArray(),
            'catalog' => $records->catalog($scope),
            'openingLeaveTypes' => AdminAccess::canCreateEmployees($permissions) || AdminAccess::canUpdateEmployees($permissions)
                ? (new LeaveTypeModel($db))->tracked($scope) : [],
        ];
        if ($org['country'] === 'IN' && $org['currency'] === 'INR'
            && $db->fieldExists('starting_profile', 'hr_employee_onboarding_salary')
            && ! array_diff(['employees', 'payroll_inputs'], $permissions)) {
            $period = (new \DateTimeImmutable('now', new \DateTimeZone($org['timezone'])))->format('Y-m');
            $data['startingDefaults'] = (new \App\Modules\Payroll\Models\PayrollApplicabilityModel($db))
                ->defaultsForMonth($scope, $period . '-01');
            $data['startingPeriod'] = $period;
        }
        if (in_array('attendance_location', $permissions, true)) {
            [, , , $data['locationBranchIds']] = $this->authorize((int) $org['id'], 'attendance_location');
        }
        return $data + (new EmployeeDirectoryModel($db))->forOrganization($scope, $employeeBranches);
    }

    protected function employeeChange(string $url, callable $operation, string $message, ?string $successPath = null)
    {
        $redirect = redirect()->to(site_url($url));
        try {
            $operation();
            if ($successPath !== null) {
                $redirect->to(site_url($successPath));
            }
            return $redirect->with('admin_notice', $message);
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        }
    }
}
