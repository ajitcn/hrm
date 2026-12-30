<?php

namespace App\Modules\Approvals\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Approvals\Models\ApprovalInboxModel;
use App\Modules\Attendance\Services\AttendanceReviewAccess;
use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Services\LeaveReviewAccess;
use App\Modules\Platform\Services\TenantEntitlements;
use CodeIgniter\Database\BaseConnection;

final class ApprovalReviewScope
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function forOrganization(array $org, int $actor): array
    {
        $access = AdminAccess::organizationAccess($actor, $org);
        $modules = (new TenantEntitlements($this->db))->availableModules((int) $org['tenant_id']);
        $sources = [];
        $attendance = null;
        foreach ((new ApprovalInboxModel($this->db))->availableKinds($modules) as $kind) {
            $permission = ApprovalInboxModel::PERMISSIONS[$kind];
            if (! in_array($permission, $access['permissions'], true)) {
                continue;
            }
            $sources[$kind] = [
                'branches' => AdminAccess::branchesFor($access, $permission),
                'reviewBranches' => match ($kind) {
                    'leave' => (new LeaveReviewAccess($this->db, $org, $actor))->reviewBranches(),
                    'correction', 'wfh', 'overtime' => ($attendance ??= new AttendanceReviewAccess($this->db, $org, $actor))->reviewBranches(),
                    default => null,
                },
            ];
            if ($kind === 'correction') {
                $sources[$kind]['selfCorrectionBranches'] = $attendance->selfCorrectionBranches();
                // Include the employee's own pending items even when someone else must decide.
                $employee = (new EmployeeModel($this->db))->activeForAccount($actor);
                if ($employee !== null && (int) $employee['company_id'] === (int) $org['id']
                    && (int) $employee['tenant_id'] === (int) $org['tenant_id']) {
                    foreach ((new AttendanceCorrectionModel($this->db))->pendingForOwner($employee) as $request) {
                        if (! $attendance->canReviewCorrection($employee, $request, null)) {
                            $sources[$kind]['trackingIds'][] = (int) $request['id'];
                            $sources[$kind]['blocked'][(int) $request['id']] = match (true) {
                                isset($request['staff_submitted_by']) => 'A staff correction requires another reviewer.',
                                $request['offboarding_submitted_by'] !== null => 'Offboarding requires a different reviewer.',
                                $sources[$kind]['selfCorrectionBranches'] === [] => 'Your account needs an active HR role to review its own corrections.',
                                default => 'Your HR role must cover both the work date branch and your current branch.',
                            };
                        } else {
                            $sources[$kind]['ownReviewIds'][] = (int) $request['id'];
                        }
                    }
                }
            }
        }
        return $sources;
    }
}
