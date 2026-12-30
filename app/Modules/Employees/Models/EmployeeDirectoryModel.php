<?php

namespace App\Modules\Employees\Models;

use App\Modules\Payroll\Models\EmployeePayrollProfileModel;
use CodeIgniter\Model;

final class EmployeeDirectoryModel extends Model
{
    public function creationEvents(array $scope, array $employees, array $onboarding): array
    {
        $ids = array_column($employees, 'id') ?: [0];
        $draftIds = array_column($onboarding, 'id') ?: [0];
        // Fetch only keys and timestamps for employees already authorized by the directory.
        $direct = $this->db->table('hr_admin_audit')
            ->select('occurred_at, id, subject_id AS employee_id, NULL AS onboarding_id', false)
            ->where(['tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'], 'action' => 'employee.created'])
            ->whereIn('subject_id', $ids);
        $started = $this->db->table('hr_admin_audit a')
            ->select('a.occurred_at, a.id, d.employee_id, d.id AS onboarding_id')
            ->join('hr_employee_onboarding d', 'd.id = a.subject_id AND d.tenant_id = a.tenant_id AND d.company_id = a.company_id')
            ->where(['a.tenant_id' => $scope['tenant_id'], 'a.company_id' => $scope['company_id']])
            ->whereIn('a.action', ['employee_onboarding.created', 'employee_onboarding.imported'])
            ->groupStart()->whereIn('d.id', $draftIds)->orWhereIn('d.employee_id', $ids)->groupEnd();

        return $direct->unionAll($started)->get()->getResultArray();
    }

    public function forOrganization(array $scope, ?array $branches = null): array
    {
        $data['employees'] = (new EmployeeModel($this->db))->listForOrganization($scope, $branches);
        $data['onboarding'] = (new EmployeeOnboardingModel($this->db))->pendingForOrganization($scope, $branches);
        $employeeIds = $branches === null ? null : array_column($data['employees'], 'id');
        $draftIds = $branches === null ? null : array_column($data['onboarding'], 'id');
        $history = new EmployeeHistoryModel($this->db);
        $data['exitDates'] = $history->currentExitDates($scope, $employeeIds);
        $data['noticeDates'] = (new EmployeeOffboardingModel($this->db))->notices($scope, $employeeIds);
        $data['probationReviews'] = $history->currentProbationReviews($scope, $employeeIds);
        $data['numbers'] = (new EmployeeNumberModel($this->db))->forOrganization($scope, $employeeIds, $draftIds);
        $data['photoOwners'] = (new EmployeeSensitiveRecordModel($this->db))->photoOwners($scope, $employeeIds, $draftIds);
        return $data;
    }

    public function detailsFor(array $employee, bool $isDraft, ?string $payrollCurrency, bool $canManageDocuments, ?string $asOf = null): array
    {
        $scope = array_intersect_key($employee, array_flip(['tenant_id', 'company_id']));
        $id = (int) $employee['id'];
        $owner = $scope + [($isDraft ? 'onboarding_id' : 'employee_id') => $id];
        $details = [
            'versions' => (new EmployeeScheduleModel($this->db, onboarding: $isDraft))->historyForEmployee($owner),
            'workBranches' => (new EmployeeWorkBranchModel($this->db))->openAssignments($employee, $isDraft),
        ];
        if (! $isDraft) {
            $details['pendingProfileRequests'] = (new ProfileRequestModel($this->db))->pendingCount($employee);
        }
        if ($canManageDocuments) {
            $details['documentExpiryDates'] = (new EmployeeDocumentModel($this->db, onboarding: $isDraft))->activeExpiryDates($employee);
        }
        if ($payrollCurrency === null) {
            return $details;
        }
        if ($isDraft) {
            $details['startingSalary'] = (new EmployeeOnboardingSalaryModel($this->db))->findForDraft($scope, $id);
        } else {
            $details['deductionPlans'] = (new EmployeeDeductionPlanModel($this->db))->listForOrganization($scope, $id);
            $details['salaryDetails'] = (new EmployeeSalaryModel($this->db))->listForOrganization($scope, $payrollCurrency, $id);
            $details['payrollProfiles'] = (new EmployeePayrollProfileModel($this->db))->forEmployee($employee, $asOf);
        }
        return $details;
    }
}
