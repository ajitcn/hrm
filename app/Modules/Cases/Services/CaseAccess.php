<?php

namespace App\Modules\Cases\Services;

use App\Modules\Cases\Models\CaseStaffModel;
use App\Modules\Cases\Models\ConfidentialCaseModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use CodeIgniter\Database\BaseConnection;

final class CaseAccess
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function requireCase(?array $case, int $actor, string $audience): array
    {
        if ($case === null) {
            throw new CaseUnavailable();
        }
        if ($audience === 'employee') {
            $employee = (new EmployeeModel($this->db))->activeForAccount($actor);
            if ($employee === null || (int) $employee['id'] !== (int) $case['employee_id']
                || (int) $employee['tenant_id'] !== (int) $case['tenant_id'] || (int) $employee['company_id'] !== (int) $case['company_id']) {
                throw new CaseUnavailable();
            }
            return $case;
        }
        $mode = $case['review_mode'];
        $sharedReview = $mode === ConfidentialCaseModel::REVIEW_SHARED;
        $allowedMode = match ($audience) {
            'routing' => $mode === ConfidentialCaseModel::REVIEW_ASSIGNED,
            'review' => $sharedReview || ($mode === ConfidentialCaseModel::REVIEW_ASSIGNED && (int) $case['assignee_id'] === $actor),
            default => false,
        };
        if (! $allowedMode) {
            throw new CaseUnavailable();
        }

        $org = (new OrganizationReadModel($this->db))->activeCompany((int) $case['company_id'], (int) $case['tenant_id']);
        $permission = $audience === 'review' ? 'case_review' : 'case_intake';
        if ($org === null || (new CaseStaffModel($this->db))->eligible($case, $permission, $actor, $sharedReview) === []
            || $this->reporterAccount($case) === $actor) {
            throw new CaseUnavailable();
        }
        return $case;
    }

    public function reporterAccount(array $case): int
    {
        return (int) (new EmployeeModel($this->db))->requireInOrganization($case, (int) $case['employee_id'])['user_id'];
    }
}
