<?php

namespace App\Modules\Access\Services;

final class ModuleActionAccess
{
    // Legacy permissions are accepted only at these endpoints. Granular selections never grant the legacy permission.
    private const MODULES = [
        'branches' => ['Branches', 'branches', ['view' => 'View', 'create' => 'Create', 'update' => 'Update', 'archive' => 'Archive and restore']],
        'masters' => ['Master data', 'masters', ['view' => 'View', 'create' => 'Create', 'update' => 'Update']],
        'settings' => ['General settings', 'settings', ['view' => 'View', 'update' => 'Update']],
        'projects' => ['Projects', 'tasks', ['view' => 'View', 'create' => 'Create', 'update' => 'Update and change status']],
        'tasks' => ['Team tasks', 'tasks', ['view' => 'View', 'create' => 'Create', 'update' => 'Update', 'review' => 'Review', 'cancel' => 'Cancel']],
        'timesheets' => ['Team timesheets', 'tasks', ['view' => 'View', 'review' => 'Review']],
        'documents' => ['Employee documents', 'employee_documents', [
            'view' => 'View list', 'create' => 'Upload', 'update' => 'Update details', 'download' => 'Download',
            'archive' => 'Archive', 'controls' => 'Manage sharing and retention',
        ]],
        'roster' => ['Shift roster', 'roster', ['view' => 'View', 'update' => 'Update']],
        'training_courses' => ['Training courses', 'training', ['view' => 'View', 'create' => 'Create', 'update' => 'Update', 'archive' => 'Archive and restore']],
        'announcements' => ['Announcements', 'announcements', ['view' => 'View', 'create' => 'Create and publish', 'archive' => 'Archive']],
        'holidays' => ['Holiday calendar', 'leave_manage', ['view' => 'View', 'create' => 'Create', 'update' => 'Update events', 'archive' => 'Archive']],
        'expense_claims' => ['Expense claims', 'expenses', ['view' => 'View', 'review' => 'Review', 'receipt' => 'Download receipts']],
        'helpdesk' => ['HR helpdesk', 'helpdesk', ['view' => 'View', 'update' => 'Update requests']],
        'performance' => ['Performance reviews', 'performance_view', [
            'view' => 'View ratings', 'create' => 'Submit ratings', 'approve' => 'Decide yearly increments',
        ]],
    ];

    public static function groups(): array
    {
        $groups = [];
        foreach (self::MODULES as $module => [$label, , $actions]) {
            foreach ($actions as $key => $action) {
                $groups[$label][$module . '_' . $key] = $action;
            }
        }
        return $groups;
    }

    public static function permissions(string $module, string $action, bool $legacy = true): array
    {
        [, $previous, $actions] = self::MODULES[$module];
        $keys = $action === 'view' ? array_keys($actions) : [$action];
        $permissions = array_map(static fn (string $key): string => $module . '_' . $key, $keys);
        if ($legacy) {
            $permissions[] = $module === 'holidays' && $action === 'view' ? 'leave' : $previous;
        }
        return $permissions;
    }

    public static function allows(array $permissions, string $module, string $action, bool $legacy = true): bool
    {
        return array_intersect(self::permissions($module, $action, $legacy), $permissions) !== [];
    }
}
