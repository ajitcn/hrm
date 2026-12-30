<?php

namespace App\Modules\Access\Services;

use App\Modules\Access\Models\OrganizationGrantModel;
use CodeIgniter\Shield\Entities\User;

final class AdminAccess
{
    public const ROLES = ['org_admin' => 'Organization Admin', 'hr' => 'HR', 'branch_manager' => 'Branch manager', 'employee' => 'Employee'];
    public const REVEAL_EMPLOYEE_PRIVATE_RECORDS = 'employee_private_reveal';
    public const EMPLOYEE_VIEW = 'employee_view';
    public const EMPLOYEE_CREATE = 'employee_create';
    public const EMPLOYEE_UPDATE = 'employee_update';

    public const PERMISSIONS = [
        'branches', 'employees', self::EMPLOYEE_VIEW, self::EMPLOYEE_CREATE, self::EMPLOYEE_UPDATE,
        'attendance', 'attendance_review', 'leave', 'leave_review', 'leave_manage',
        'planner', 'masters', 'settings', 'payroll_inputs', 'payroll_input_review', 'payroll_attendance_review',
        'payroll_statutory_manage', 'payroll_statutory_review',
        'payroll_statutory_reconcile', 'payroll_statutory_amount_review',
        'payroll_run_prepare', 'payroll_run_approve', 'payroll_run_publish', 'payroll_run_settle',
        'payroll_statutory_filing',
        'payroll_bank_file',
        'employee_documents', 'employee_identity', self::REVEAL_EMPLOYEE_PRIVATE_RECORDS, 'attendance_location',
        'training', 'tasks',
        'case_intake', 'case_review',
        'duties', 'expenses', 'expense_settle',
        'announcements', 'roster', 'helpdesk',
    ];
    public const TEAM_PERMISSIONS = ['attendance', 'planner', 'leave', 'tasks', 'duties', 'roster'];
    private const BRANCH_HR_PERMISSIONS = [
        'employees', self::EMPLOYEE_VIEW, self::EMPLOYEE_CREATE, self::EMPLOYEE_UPDATE,
        'attendance_review', 'leave_review', 'attendance_location', 'case_review', 'employee_invite',
        'employee_documents', 'employee_identity', self::REVEAL_EMPLOYEE_PRIVATE_RECORDS,
        'training', 'expenses', 'expense_settle', 'helpdesk', 'announcements', 'payroll_inputs',
        'performance_view', 'performance_create', 'performance_approve',
        'branches_view', 'branches_update', 'holidays_create', 'holidays_update', 'holidays_archive', 'floating_holidays', 'branch_defaults',
        'employee_leave_manage',
        'change_history',
    ];

    public static function rolePermissions(): array
    {
        return [...self::PERMISSIONS, ...array_keys(array_merge(...array_values(ModuleActionAccess::groups())))];
    }

    public static function canViewEmployees(array $permissions): bool
    {
        return array_intersect(['employees', self::EMPLOYEE_VIEW, self::EMPLOYEE_CREATE, self::EMPLOYEE_UPDATE], $permissions) !== [];
    }

    public static function canCreateEmployees(array $permissions): bool
    {
        return array_intersect(['employees', self::EMPLOYEE_CREATE], $permissions) !== [];
    }

    public static function canUpdateEmployees(array $permissions): bool
    {
        return array_intersect(['employees', self::EMPLOYEE_UPDATE], $permissions) !== [];
    }

    public static function organizations(int $userId): array
    {
        return (new OrganizationGrantModel())->workspaceOrganizations($userId);
    }

    public static function organizationPermissions(int $userId, array $org): array
    {
        return self::organizationAccess($userId, $org)['permissions'];
    }

    public static function organizationAccess(int $userId, array $org): array
    {
        $company = self::companyPermissions($userId, $org);
        $team = (new OrganizationGrantModel())->teamGrants($userId, $org);
        $branchPermissions = [];
        foreach ($team as $grant) {
            if ($grant['branch_id'] === null) {
                continue;
            }
            $granted = $grant['role'] === 'hr' ? [...self::TEAM_PERMISSIONS, ...self::BRANCH_HR_PERMISSIONS] : self::TEAM_PERMISSIONS;
            foreach ($granted as $permission) {
                $id = (int) $grant['branch_id'];
                $branchPermissions[$permission][$id] = $id;
            }
        }
        $branchPermissions = array_map('array_values', $branchPermissions);

        return [
            'company' => $company,
            'branchPermissions' => $branchPermissions,
            'permissions' => array_values(array_unique([...$company, ...array_keys($branchPermissions)])),
        ];
    }

    /** Null represents company-wide access. An empty list grants access to no branches. */
    public static function branchesFor(array $access, string|array $permissions): ?array
    {
        $required = (array) $permissions;
        if (array_intersect($required, $access['company']) !== []) {
            return null;
        }
        $branches = [];
        foreach ($required as $permission) {
            array_push($branches, ...($access['branchPermissions'][$permission] ?? []));
        }
        return array_values(array_unique($branches));
    }

    public static function requireBranch(?array $branches, int $branch): void
    {
        if ($branches !== null && ! in_array($branch, $branches, true)) {
            throw new \DomainException('This record is outside your assigned HR branches.');
        }
    }

    public static function permissionsForBranch(array $access, int $branch): array
    {
        $branchPermissions = array_filter($access['branchPermissions'], static fn (array $ids): bool => in_array($branch, $ids, true));
        return array_values(array_unique([...$access['company'], ...array_keys($branchPermissions)]));
    }

    public static function intersectBranches(?array $first, ?array $second): ?array
    {
        return $first === null ? $second : ($second === null ? $first : array_values(array_intersect($first, $second)));
    }

    public static function canInviteEmployees(array $permissions): bool
    {
        return array_intersect(['users', 'employee_invite'], $permissions) !== [];
    }

    public static function hasCompanyHrAuthority(int $userId, array $scope): bool
    {
        return (new OrganizationGrantModel(db_connect()))->hasCompanyHrAuthority($userId, $scope);
    }

    private static function companyPermissions(int $userId, array $org): array
    {
        $db = db_connect();
        $scope = ['tenant_id' => $org['tenant_id'], 'company_id' => $org['id']];
        $grants = $db->table('hr_access_grants')->select('role')
            ->where($scope + ['user_id' => $userId, 'branch_id' => null, 'revoked_at' => null])->get()->getResultArray();
        $roles = array_column($grants, 'role');
        if (array_intersect(['org_admin', 'hr'], $roles) !== []) {
            return [...self::rolePermissions(), 'users', 'roles', 'audit'];
        }
        $permissions = [];
        foreach ($db->table('hr_org_catalog')->where($scope + ['kind' => 'role'])->get()->getResultArray() as $role) {
            if (in_array('custom_' . $role['id'], $roles, true)) {
                $permissions = array_merge($permissions, json_decode($role['permissions'], true) ?? []);
            }
        }
        return array_values(array_intersect(self::rolePermissions(), $permissions));
    }

    public static function platform(?User $user): bool
    {
        return $user !== null && $user->isActivated() && ! $user->isBanned() && $user->inGroup('superadmin');
    }

    public static function branches(int $userId)
    {
        $db = db_connect();
        return $db->table('hr_branches b')
            ->select('b.id, b.name, b.timezone, c.name AS company_name')
            ->distinct()
            ->join('hr_companies c', 'c.tenant_id = b.tenant_id AND c.id = b.company_id')
            ->join('hr_access_grants g', 'g.tenant_id = b.tenant_id AND g.company_id = b.company_id AND (g.branch_id = b.id OR g.branch_id IS NULL)')
            ->where('g.user_id', $userId)
            ->whereIn('g.role', ['org_admin', 'hr', 'branch_manager'])
            ->where('g.revoked_at', null)->where('c.archived_at', null)->where('b.archived_at', null);
    }
}
