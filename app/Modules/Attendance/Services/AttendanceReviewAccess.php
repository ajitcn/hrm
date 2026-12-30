<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Access\Models\OrganizationGrantModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class AttendanceReviewAccess
{
    private array $access;
    private array $team;

    public function __construct(BaseConnection $db, array $company, public readonly int $actor)
    {
        $this->access = AdminAccess::organizationAccess($actor, $company);
        $this->team = (new OrganizationGrantModel($db))->teamGrants($actor, $company);
    }

    public function canReview(array $employee, int $branch, ?int $managerUser): bool
    {
        if ($this->actor === (int) $employee['user_id'] || ! in_array('attendance', $this->access['permissions'], true)) {
            return false;
        }
        $currentBranch = (int) $employee['branch_id'];
        $viewBranches = AdminAccess::branchesFor($this->access, 'attendance');
        if ($viewBranches !== null && array_diff([$branch, $currentBranch], $viewBranches) !== []) {
            return false;
        }
        if ($managerUser === $this->actor) {
            return true;
        }
        $reviewBranches = $this->reviewBranches();
        return $reviewBranches === null || array_diff([$branch, $currentBranch], $reviewBranches) === [];
    }

    /** Company-wide reviewers return null. Reporting managers may also review their scoped direct reports. */
    public function reviewBranches(): ?array
    {
        $branches = array_column($this->team, 'branch_id');
        if (in_array(null, $branches, true) || in_array('attendance_review', $this->access['company'], true)) {
            return null;
        }
        return array_values(array_unique(array_map('intval', $branches)));
    }

    /** Only active HR grants can enable self-review. Other roles cannot extend that scope. */
    public function selfCorrectionBranches(): ?array
    {
        $branches = [];
        foreach ($this->team as $grant) {
            if ($grant['role'] !== 'hr') {
                continue;
            }
            if ($grant['branch_id'] === null) {
                return null;
            }
            $branches[] = (int) $grant['branch_id'];
        }
        return $branches;
    }

    /** Staff entry for another employee requires HR coverage of both placements. */
    public function canApplyDirectly(array $employee, int $branch): bool
    {
        $hrBranches = $this->selfCorrectionBranches();
        return ($hrBranches === null || array_diff([$branch, (int) $employee['branch_id']], $hrBranches) === [])
            && $this->canPropose($employee, $branch);
    }

    public function canReviewCorrection(array $employee, array $request, ?int $managerUser): bool
    {
        $branch = (int) $request['branch_id'];
        $submitter = $request['offboarding_submitted_by'] ?? $request['staff_submitted_by'] ?? null;
        if ($submitter !== null) {
            if ($this->actor === (int) $employee['user_id']) {
                return false;
            }
            if ($this->actor === (int) $submitter) {
                return $this->canApplyDirectly($employee, $branch);
            }
        }
        if ($this->actor !== (int) $employee['user_id']) {
            return $this->canReview($employee, $branch, $managerUser);
        }

        $hrBranches = $this->selfCorrectionBranches();
        return (bool) $employee['active']
            && ($request['offboarding_submitted_by'] ?? null) === null
            && in_array('attendance', $this->access['permissions'], true)
            && ($hrBranches === null || array_diff([$branch, (int) $employee['branch_id']], $hrBranches) === []);
    }

    public function canPropose(array $employee, int $branch): bool
    {
        $allowed = AdminAccess::branchesFor($this->access, 'attendance_review');
        return in_array('attendance_review', $this->access['permissions'], true)
            && ($allowed === null || array_diff([$branch, (int) $employee['branch_id']], $allowed) === [])
            && $this->canReview($employee, $branch, null);
    }

    public function requireReview(array $employee, int $branch, ?int $managerUser): void
    {
        if (! $this->canReview($employee, $branch, $managerUser)) {
            throw new DomainException('You cannot review attendance for this employee.');
        }
    }
}
