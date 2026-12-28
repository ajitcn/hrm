<?php

namespace App\Modules\Organizations\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Access\Services\ModuleActionAccess;

final class RolePermissions
{
    public const GROUPS = [
        'Employee' => [
            AdminAccess::EMPLOYEE_VIEW => 'View',
            AdminAccess::EMPLOYEE_CREATE => 'Create',
            AdminAccess::EMPLOYEE_UPDATE => 'Update',
            'employees' => 'Full administration',
            'employee_identity' => 'Manage identity records',
            AdminAccess::REVEAL_EMPLOYEE_PRIVATE_RECORDS => 'View full private records',
        ],
        'Attendance' => [
            'attendance' => 'View',
            'attendance_review' => 'Review corrections and record approved leave',
            'attendance_location' => 'Manage attendance locations',
        ],
        'Leave' => [
            'leave' => 'View',
            'leave_review' => 'Review requests',
            'leave_manage' => 'Manage types, balances and holidays',
        ],
        'Work and scheduling' => [
            'planner' => 'Manage work planner',
            'tasks' => 'Full task, project and timesheet administration',
            'duties' => 'Assign and review field duties',
        ],
        'Payroll' => [
            'payroll_inputs' => 'Manage payroll inputs',
            'payroll_input_review' => 'Review one-time inputs',
            'payroll_attendance_review' => 'Finalize attendance',
            'payroll_run_prepare' => 'Prepare payroll runs',
            'payroll_run_approve' => 'Approve and lock runs',
            'payroll_run_publish' => 'Publish payslips',
            'payroll_run_settle' => 'Export register and record settlement',
            'payroll_bank_file' => 'Download bank files',
        ],
        'Statutory payroll' => [
            'payroll_statutory_manage' => 'Propose policies',
            'payroll_statutory_review' => 'Review policies',
            'payroll_statutory_reconcile' => 'Record amounts',
            'payroll_statutory_amount_review' => 'Review amounts',
            'payroll_statutory_filing' => 'Prepare workpapers and track filings',
        ],
        'Training' => ['training' => 'Manage courses and qualifications'],
        'Confidential cases' => ['case_intake' => 'Route existing cases', 'case_review' => 'Review confidential cases'],
    ];

    public static function groups(): array
    {
        $groups = ['Employee' => self::GROUPS['Employee']] + ModuleActionAccess::groups() + self::GROUPS;
        foreach ([
            'Branches' => ['branches' => 'Full administration'],
            'Master data' => ['masters' => 'Full administration'],
            'General settings' => ['settings' => 'Full settings and defaults administration'],
            'Announcements' => ['announcements' => 'Full administration'],
            'Shift roster' => ['roster' => 'Full roster administration'],
            'Employee documents' => ['employee_documents' => 'Full document administration'],
            'Expense claims' => ['expenses' => 'Full claim review and receipt access', 'expense_settle' => 'Record payments and payroll handoffs'],
            'HR helpdesk' => ['helpdesk' => 'Full administration'],
        ] as $module => $legacy) {
            $groups[$module] += $legacy;
        }
        return $groups;
    }

    public static function selectedActions(array $selected): array
    {
        $groups = [];
        $keys = array_fill_keys(array_filter($selected, 'is_string'), true);
        foreach (self::groups() as $module => $actions) {
            $matched = array_intersect_key($actions, $keys);
            if ($matched !== []) {
                $groups[$module] = array_values($matched);
            }
        }
        return $groups;
    }
}
