<?php

namespace App\Modules\Organizations\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Access\Services\ModuleActionAccess;
use App\Modules\Approvals\Models\ApprovalInboxModel;
use App\Modules\Platform\Services\TenantEntitlements;

final class OrganizationNavigation
{
    private const WORK_SCHEDULING = 'Work & scheduling';
    private const HR_SERVICES = 'HR services';
    private const PAYROLL = 'Payroll & Salary';

    private const OVERVIEW_GROUPS = [
        'People and operations' => [
            'employees' => ['people', 'Employees', 'Employee records and onboarding'],
            'attendance' => ['clock', 'Attendance', 'Tap In, Tap Out and daily work summaries'],
            'planner' => ['grid', 'Work planner', 'Shifts and weekly offs by branch'],
            'duties' => ['calendar', 'Field duties', 'Branch visits and outstation assignments'],
            'expenses' => ['file', 'Expense claims', 'Review submitted expenses and reimbursements'],
            'branches' => ['building', 'Branches', 'Work locations and time zones'],
        ],
        'Configuration and access' => [
            'users' => ['mail', 'Users', 'Invitations and account access'],
            'roles' => ['key', 'Roles and permissions', 'Access rules for each role'],
            'audit' => ['audit', 'Access history', 'Invitations, roles and grant changes'],
            'masters' => ['grid', 'Organization masters', 'Departments, designations, shifts, weekly days off and policies'],
            'settings' => ['settings', 'Organization settings', 'Organization and branch defaults'],
        ],
    ];

    public function overviewGroups(int $company, array $permissions, ?int $tenant = null): array
    {
        $groups = [];
        $permissions = $this->planPermissions($permissions, $tenant);
        $allowed = array_flip($permissions);
        if (AdminAccess::canViewEmployees($permissions)) {
            $allowed['employees'] = true;
        }
        foreach (['branches', 'masters', 'settings'] as $module) {
            if (ModuleActionAccess::allows($permissions, $module, 'view', false)) {
                $allowed[$module] = true;
            }
        }
        if (ModuleActionAccess::allows($permissions, 'expense_claims', 'view', false)) {
            $allowed['expenses'] = true;
        }
        foreach (self::OVERVIEW_GROUPS as $heading => $links) {
            foreach (array_intersect_key($links, $allowed) as $path => [$icon, $label, $description]) {
                $groups[$heading][] = compact('icon', 'label', 'description') + ['url' => site_url("organization/$company/$path")];
            }
        }
        return $groups;
    }

    private const SUBMENU_ICONS = ['Work' => 'clock', 'Leave' => 'calendar'];

    private const EMPLOYEE_PAGES = [
        ['employees', 'Employees', 'people', 'employees'],
        ['probation-reviews', 'Probation reviews', 'clock', 'employees/probation', ['employees']],
        ['performance', 'Performance reviews', 'audit', 'performance'],
        ['future-starters', 'Future starters', 'calendar', 'employees/future-starters', ['employees']],
        ['leavers', 'Leavers', 'exit', 'employees/leavers', ['employees']],
        ['reporting-lines', 'Reporting lines', 'people', 'employees/reporting-lines', ['employees']],
        ['access-holders', 'Access holders', 'key', 'employees/access-holders', ['employees', 'users']],
        ['expiring-documents', 'Expiring documents', 'file', 'employees/expiring-documents', ['employees', 'employee_documents']],
        ['employee-bulk', 'Bulk actions', 'list', 'employees/bulk', ['employees']],
        ['training', 'Training & qualifications', 'file', 'training', ['employees', 'training']],
        ['training-courses', 'Training courses', 'file', 'training/courses', ['training_courses_view']],
    ];

    private const PEOPLE_GROUPS = [
        ['Employee records', 'people', self::EMPLOYEE_PAGES],
        ['Attendance & leave', 'clock', [
            ['attendance', 'Attendance & work reports', 'clock', 'attendance'],
            ['attendance-daily', 'Daily status', 'calendar', 'attendance/daily', ['attendance']],
            ['attendance-register', 'Attendance register', 'list', 'attendance/register', ['attendance']],
            ['attendance-corrections', 'Attendance corrections', 'audit', 'attendance/corrections', ['attendance']],
            ['attendance-verification', 'Employee attendance verification', 'audit', 'attendance/verification', ['attendance']],
            ['attendance-month-end', 'Attendance month-end', 'calendar', 'attendance/month-end', ['attendance']],
            ['leave', 'Leave', 'calendar', 'leave'],
            ['overtime', 'Overtime', 'clock', 'attendance/overtime', ['attendance']],
            ['work-from-home', 'Work from home', 'home', 'attendance/wfh', ['attendance']],
        ]],
        [self::PAYROLL, 'deduction', [
            ['payroll-dashboard', 'Payroll Dashboard', 'grid', 'payroll/dashboard', ['employees', 'payroll_inputs']],
            ['payroll-salaries', 'Employee Salaries', 'people', 'payroll/salaries', ['employees', 'payroll_inputs']],
            ['payroll-preparation', 'Process Payroll', 'calendar', 'payroll/preparation', ['employees', 'payroll_inputs']],
            ['payroll-final', 'Payslips & Payments', 'audit', 'payroll/final', ['employees', 'payroll_inputs', 'attendance', 'leave']],
            ['payroll-settings', 'Payroll Settings', 'settings', 'payroll/settings', ['employees', 'payroll_inputs']],
        ]],
        [self::WORK_SCHEDULING, 'grid', [
            ['planner', 'Work planner', 'grid', 'planner'],
            ['roster', 'Shift roster', 'calendar', 'planner/roster', ['roster']],
            ['tasks', 'Team tasks', 'list', 'tasks'],
            ['timesheets', 'Team timesheets', 'clock', 'timesheets', ['tasks']],
            ['projects', 'Projects', 'file', 'projects', ['tasks']],
            ['duties', 'Field duties', 'calendar', 'duties'],
            ['operations-reports', 'Operations reports', 'list', 'reports', ['attendance']],
        ]],
        [self::HR_SERVICES, 'mail', [
            ['helpdesk', 'HR helpdesk', 'mail', 'helpdesk'],
            ['announcements', 'Announcements', 'mail', 'announcements'],
            ['expenses', 'Expense claims', 'file', 'expenses'],
        ]],
    ];

    private const CONFIGURATION = [
        ['Branches', 'building', ['' => [
            ['branches', 'Branch directory', 'building', 'branches'],
            ['attendance-location', 'Attendance location', 'building', 'attendance/location', ['attendance_location']],
            ['employee-attendance-locations', 'Employee locations', 'profile', 'attendance/location/employees', ['attendance_location']],
            ['holidays', 'Holiday calendar', 'calendar', 'leave/holidays', ['leave', 'leave_manage']],
            ['floating-holidays', 'Floating holidays', 'calendar', 'leave/floating-holidays', ['leave', 'leave_manage']],
        ]]],
        ['Organization', 'people', ['' => [
            ['departments', 'Departments', 'grid', 'masters/departments', ['masters']],
            ['designations', 'Designations', 'profile', 'masters/designations', ['masters']],
            ['document-categories', 'Document categories', 'file', 'masters/document-categories', ['masters']],
            ['users', 'Users & access', 'mail', 'users'],
            ['roles', 'Roles & permissions', 'key', 'roles'],
            ['audit', 'Audit history', 'audit', 'audit'],
        ]]],
        ['Settings', 'settings', [
            '' => [
                ['settings', 'General settings', 'settings', 'settings'],
            ],
            'Work' => [
                ['work-defaults', 'Work defaults', 'settings', 'settings/defaults/work', ['settings']],
                ['shifts', 'Shifts', 'clock', 'masters/shifts', ['masters']],
                ['weekly-off', 'Weekly off patterns', 'calendar', 'masters/weekly-off', ['masters']],
                ['attendance-policies', 'Attendance policies', 'clock', 'masters/attendance-policies', ['masters']],
            ],
            'Leave' => [
                ['leave-policies', 'Leave policies', 'file', 'masters/leave-policies', ['masters']],
                ['leave-defaults', 'Leave defaults', 'settings', 'settings/defaults/leave', ['settings', 'leave_manage']],
                ['leave-setup', 'Leave types & balances', 'list', 'leave/setup', ['leave', 'leave_manage']],
                ['leave-rules', 'Leave rules', 'grid', 'leave/rules', ['leave', 'leave_manage']],
                ['leave-credits', 'Post leave credits', 'plus', 'leave/credits', ['leave', 'leave_manage']],
                ['leave-routing', 'Reviewer assignments', 'people', 'leave/routing', ['leave', 'leave_manage']],
            ],
        ]],
    ];

    public function forOrganization(
        int $id,
        array $permissions,
        string $current,
        ?int $tenant = null,
        ?array $companyPermissions = null,
        ?string $payrollMonth = null,
    ): array
    {
        $permissions = $this->planPermissions($permissions, $tenant);
        $companyPermissions = $this->planPermissions($companyPermissions ?? $permissions, $tenant);
        $base = site_url("organization/$id");
        $configuration = [];
        $title = null;
        $peopleGroups = [];
        $workspaceGroup = [];
        foreach (self::PEOPLE_GROUPS as [$label, $icon, $items]) {
            $links = $this->links($items, $base, $label === self::PAYROLL ? $companyPermissions : $permissions, $current);
            if ($links === []) {
                continue;
            }
            $active = array_search(true, array_column($links, 'current'), true);
            if ($active !== false) {
                if ($label === self::PAYROLL && $payrollMonth !== null) {
                    foreach ($links as $index => $link) {
                        $links[$index]['url'] .= '?' . http_build_query(['month' => $payrollMonth]);
                    }
                }
                $title = $links[$active]['label'];
                $workspaceClass = match ($label) {
                    'Attendance & leave' => 'attendance-leave-workspace',
                    self::WORK_SCHEDULING => 'work-scheduling-workspace',
                    self::HR_SERVICES => 'hr-services-workspace',
                    self::PAYROLL => 'payroll-workspace',
                    default => null,
                };
                if ($workspaceClass !== null) {
                    $workspaceGroup = [
                        'label' => $label === self::PAYROLL ? 'Payroll pages' : $label, 'class' => $workspaceClass,
                        'tabs' => count($links) < 2 ? [] : array_map(static fn (array $link): array => [
                            'label' => $link['label'], 'href' => $link['url'], 'current' => $link['current'], 'icon' => $link['icon'],
                        ], $links),
                    ];
                }
            }
            $peopleGroups[] = [
                'label' => $label, 'icon' => $icon, 'open' => $active !== false,
                'sections' => [['heading' => '', 'icon' => null, 'links' => $links]],
            ];
        }
        $configurationCurrent = $current === 'branch-add' ? 'branches' : $current;
        foreach (self::CONFIGURATION as [$label, $icon, $categories]) {
            $sections = [];
            $open = $current === 'masters' && $label === 'Organization';
            foreach ($categories as $category => $items) {
                $links = $this->links($items, $base, $permissions, $configurationCurrent);
                if ($links === []) {
                    continue;
                }
                $sections[] = [
                    'heading' => count($links) > 1 ? $category : '',
                    'icon' => self::SUBMENU_ICONS[$category] ?? null,
                    'links' => $links,
                ];
                foreach ($links as $link) {
                    if ($link['current']) {
                        $title = $link['label'];
                        $open = true;
                    }
                }
            }
            if ($sections !== []) {
                $configuration[] = compact('label', 'icon', 'sections', 'open');
            }
        }
        $people = [];
        if (array_intersect($permissions, ApprovalInboxModel::PERMISSIONS) !== []) {
            $people[] = ['url' => "$base/approvals", 'label' => 'Approvals', 'icon' => 'audit', 'current' => $current === 'approvals'];
        }
        if (array_intersect(['case_intake', 'case_review'], $permissions) !== []) {
            $people[] = ['url' => "$base/cases", 'label' => 'Confidential cases', 'icon' => 'audit', 'current' => $current === 'confidential-cases'];
        }
        return [
            'base' => $base,
            'title' => $title,
            'overview' => $current === 'overview',
            'people' => $people,
            'peopleGroups' => $peopleGroups,
            'workspaceGroup' => $workspaceGroup,
            'configuration' => $configuration,
        ];
    }

    public function menu(array $navigation, string $name, bool $hasEmployeeRecord): array
    {
        $sections = [];
        $peopleGroups = $navigation['peopleGroups'];
        if ($navigation['people'] !== [] || $peopleGroups !== []) {
            $sections[] = ['label' => 'People', 'icon' => 'people', 'links' => $navigation['people'], 'groups' => $peopleGroups];
        }
        if ($navigation['configuration'] !== []) {
            $sections[] = ['label' => 'Configuration', 'icon' => 'settings', 'links' => [], 'groups' => $navigation['configuration']];
        }
        $selfService = $hasEmployeeRecord ? [
            ['my-attendance', 'My attendance', 'clock'],
            ['my-profile', 'My profile', 'profile'],
            ['my-requests', 'My requests', 'audit'],
            ['my-leave', 'My leave', 'calendar'],
            ['my-payslips', 'My payslips', 'file'],
        ] : [];
        $selfService[] = ['invitation', 'Accept invitation', 'mail'];
        $links = array_map(static fn (array $item): array => [
            'url' => site_url($item[0]), 'label' => $item[1], 'icon' => $item[2], 'current' => false,
        ], $selfService);

        return [
            'organization' => plain_label($name),
            'topLinks' => [
                ['url' => $navigation['base'] . '/overview', 'label' => 'Overview', 'icon' => 'home', 'current' => $navigation['overview']],
            ],
            'sections' => $sections,
            'bottomGroups' => [[
                'label' => 'Self-service', 'icon' => 'profile', 'open' => false,
                'sections' => [['heading' => '', 'icon' => null, 'links' => $links]],
            ]],
        ];
    }

    private function links(array $items, string $base, array $permissions, string $current): array
    {
        $links = [];
        foreach ($items as $item) {
            [$key, $label, $icon, $path] = $item;
            if ($key === 'timesheets' && ! db_connect()->tableExists('hr_timesheets')) {
                continue;
            }
            if ($key === 'performance') {
                if (AdminAccess::canViewEmployees($permissions) && ModuleActionAccess::allows($permissions, 'performance', 'view', false)) {
                    $links[] = ['label' => $label, 'icon' => $icon, 'url' => "$base/$path", 'current' => $key === $current];
                }
                continue;
            }
            $module = match ($key) {
                'departments', 'designations', 'document-categories', 'shifts', 'weekly-off', 'attendance-policies', 'leave-policies' => 'masters',
                'branches', 'settings', 'holidays', 'roster', 'tasks', 'projects', 'timesheets', 'announcements', 'helpdesk' => $key,
                'expenses' => 'expense_claims',
                'training-courses' => 'training_courses',
                default => null,
            };
            if ($key === 'training-courses' && array_diff(['employees', 'training'], $permissions) === []) {
                continue;
            }
            $scopedAccess = match ($key) {
                'audit' => in_array('change_history', $permissions, true),
                'work-defaults', 'leave-defaults' => in_array('branch_defaults', $permissions, true),
                'floating-holidays' => in_array('floating_holidays', $permissions, true),
                'leave-setup', 'leave-credits' => in_array('employee_leave_manage', $permissions, true),
                default => false,
            };
            if (($key === 'employees' && AdminAccess::canViewEmployees($permissions))
                || ($key === 'expiring-documents' && AdminAccess::canViewEmployees($permissions)
                    && ModuleActionAccess::allows($permissions, 'documents', 'view', false))
                || ($module !== null && ModuleActionAccess::allows($permissions, $module, 'view', false))
                || $scopedAccess || array_diff($item[4] ?? [$key], $permissions) === []) {
                $links[] = ['key' => $key, 'label' => $label, 'icon' => $icon, 'url' => "$base/$path", 'current' => $key === $current];
            }
        }
        return $links;
    }

    private function planPermissions(array $permissions, ?int $tenant): array
    {
        if ($tenant === null) {
            return $permissions;
        }
        $modules = (new TenantEntitlements(db_connect()))->availableModules($tenant);
        $permissionByModule = ['work' => 'tasks', 'duties' => 'duties', 'expenses' => 'expenses', 'training' => 'training'];
        $unavailable = array_flip(array_diff(array_keys($permissionByModule), $modules));
        $excluded = array_values(array_intersect_key($permissionByModule, $unavailable));
        if (isset($unavailable['work'])) {
            array_push($excluded, ...ModuleActionAccess::permissions('tasks', 'view', false), ...ModuleActionAccess::permissions('projects', 'view', false),
                ...ModuleActionAccess::permissions('timesheets', 'view', false));
        }
        if (isset($unavailable['training'])) {
            array_push($excluded, ...ModuleActionAccess::permissions('training_courses', 'view', false));
        }
        if (isset($unavailable['expenses'])) {
            array_push($excluded, ...ModuleActionAccess::permissions('expense_claims', 'view', false));
        }
        return array_values(array_diff($permissions, $excluded));
    }
}
