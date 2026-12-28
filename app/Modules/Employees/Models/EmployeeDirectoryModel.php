<?php

namespace App\Modules\Employees\Models;

use App\Modules\Payroll\Models\EmployeePayrollProfileModel;
use CodeIgniter\Model;

final class EmployeeDirectoryModel extends Model
{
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

    public function detailsFor(array $employee, bool $isDraft, ?string $payrollCurrency, bool $canManageDocuments): array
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
            $details['payrollProfiles'] = (new EmployeePayrollProfileModel($this->db))->forEmployee($employee);
        }
        return $details;
    }
}
