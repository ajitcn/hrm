<?php

namespace App\Modules\Organizations\Services;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;

final class RoleDirectoryPresenter
{
    private const VISIBLE_PERMISSION_GROUPS = 2;

    private const BUILT_IN = [
        'org_admin' => ['Entire organization', 'Manage organization users, roles, settings, and HR modules.'],
        'hr' => ['Organization or assigned branch', 'Manage HR records and approve requests within the assigned scope. An organization-wide grant includes organization settings and access management.'],
        'branch_manager' => ['Assigned branch', 'Access team attendance, leave, planning, tasks, field duties, and rosters for the assigned branch.'],
        'employee' => ['Own employee record', 'Use employee self-service for personal records, attendance, and requests.'],
    ];

    public function prepare(array $catalog, string $search): array
    {
        [$panel] = (new CatalogPresenter())->prepare($catalog, ['role' => 'Role'], '');
        $directory = [];
        foreach (self::BUILT_IN as $role => [$scope, $summary]) {
            $directory[] = $this->builtIn(AdminAccess::ROLES[$role], $scope, $summary);
        }
        $directory[] = $this->builtIn('Platform Super Admin', 'Platform', 'Manage tenants and organizations and appoint organization admins.');

        foreach ($panel['rows'] as $row) {
            $permissionGroups = RolePermissions::selectedActions($row['form']['permissions']);
            $visible = array_slice($permissionGroups, 0, self::VISIBLE_PERMISSION_GROUPS, true);
            $additional = array_slice($permissionGroups, self::VISIBLE_PERMISSION_GROUPS, null, true);
            $row['roleType'] = ['badge' => 'Custom', 'tone' => 'info'];
            $row['subtitle'] = 'Custom';
            $row['cells'] = [
                'Entire organization',
                [
                    'visible' => $visible,
                    'additional' => $additional,
                    'additionalLabel' => count($additional) . (count($additional) === 1 ? ' more module' : ' more modules'),
                    'expandAdditional' => $search !== '' && mb_stripos($this->permissionSearchTerms($additional), $search) !== false,
                    'searchTerms' => $this->permissionSearchTerms($permissionGroups),
                ],
            ];
            $directory[] = $row;
        }
        $matches = array_values(array_filter($directory, static function (array $row) use ($search): bool {
            [$scope, $permissions] = $row['cells'];
            $access = is_array($permissions) ? $permissions['searchTerms'] : $permissions;
            return $search === '' || mb_stripos(implode(' ', [$row['name'], $row['subtitle'], $scope, $access]), $search) !== false;
        }));

        $panel['columns'] = ['Scope', 'Permissions'];
        $panel['directoryRows'] = $matches;
        $panel['rows'] = array_filter($matches, static fn (array $row): bool => isset($row['item']));
        $panel['meta'] = RecordQuery::countLabel(count($matches), count($directory), 'role', 'roles');
        $panel['responsiveRows'] = true;
        $panel['cellViews'] = [
            'App\Modules\Organizations\Views\role_scope_cell',
            'App\Modules\Organizations\Views\role_permissions_cell',
        ];
        $panel['subtitleView'] = 'App\Modules\Organizations\Views\role_type_badge';
        return [$panel];
    }

    private function permissionSearchTerms(array $groups): string
    {
        return implode(' ', [...array_keys($groups), ...array_merge(...array_values($groups))]);
    }

    private function builtIn(string $name, string $scope, string $summary): array
    {
        return [
            'name' => $name, 'subtitle' => 'Built-in', 'roleType' => ['badge' => 'Built-in', 'tone' => 'neutral'],
            'cells' => [$scope, $summary],
        ];
    }
}
