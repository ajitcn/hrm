<?php

namespace App\Modules\Leave\Services;

use App\Modules\Access\Models\OrganizationGrantModel;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Access\Services\ModuleActionAccess;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class LeaveReviewAccess
{
    private array $access;
    private array $team;

    public function __construct(BaseConnection $db, array $company, private int $actor)
    {
        $this->access = AdminAccess::organizationAccess($actor, $company);
        $this->team = (new OrganizationGrantModel($db))->teamGrants($actor, $company);
    }

    public function reviewBranches(): ?array
    {
        $branches = array_column($this->team, 'branch_id');
        if (in_array(null, $branches, true) || in_array('leave_review', $this->access['company'], true)) {
            return null;
        }
        return array_values(array_unique(array_map('intval', $branches)));
    }

    public function covers(int $branch): bool
    {
        $review = $this->reviewBranches();
        $viewBranches = AdminAccess::branchesFor($this->access, 'leave');
        $canView = $viewBranches === null || ($branch > 0 && in_array($branch, $viewBranches, true));
        return $canView && ($review === null || ($branch > 0 && in_array($branch, $review, true)));
    }

    public function requireReview(array $employee, int $originalBranch, ?int $manager): void
    {
        $branches = [$originalBranch, (int) $employee['branch_id']];
        $reviewScope = $this->reviewBranches();
        $viewBranches = AdminAccess::branchesFor($this->access, 'leave');
        $canView = $viewBranches === null || array_diff($branches, $viewBranches) === [];
        if ($this->actor === (int) $employee['user_id'] || ! in_array('leave', $this->access['permissions'], true)
            || ! $canView || ($manager !== $this->actor && $reviewScope !== null && array_diff($branches, $reviewScope) !== [])) {
            throw new DomainException('You cannot review leave for this employee.');
        }
    }

    public function requireManagement(): void
    {
        if (! in_array('leave_manage', $this->access['company'], true) || ! in_array('leave', $this->access['company'], true)) {
            throw new DomainException('You need organization-wide leave setup permission.');
        }
    }

    public function balanceBranches(): ?array
    {
        return array_diff(['leave', 'leave_manage'], $this->access['company']) === []
            ? null : AdminAccess::branchesFor($this->access, 'employee_leave_manage');
    }

    public function calendarBranches(string $action): ?array
    {
        if (array_diff(['leave', 'leave_manage'], $this->access['company']) === []) {
            return null;
        }
        return AdminAccess::branchesFor($this->access, ModuleActionAccess::permissions('holidays', $action, false));
    }
}
