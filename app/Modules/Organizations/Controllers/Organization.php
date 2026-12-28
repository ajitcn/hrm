<?php

namespace App\Modules\Organizations\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Services\OrganizationDashboard;
use App\Modules\Organizations\Services\OrganizationNavigation;
use DateTimeImmutable;
use DomainException;

final class Organization extends OrganizationController
{
    public const SECTIONS = [
        'overview' => 'Overview',
        'branches' => 'Branches',
        'users' => 'Users & access',
        'employees' => 'Employees',
        'attendance' => 'Attendance & work reports',
        'leave' => 'Leave',
        'planner' => 'Work planner',
        'masters' => 'Organization masters',
        'roles' => 'Roles & permissions',
        'audit' => 'Access history',
        'settings' => 'Settings',
    ];

    public function index()
    {
        $userId = (int) auth()->id();
        $organizations = array_filter(
            AdminAccess::organizations($userId),
            static fn (array $org): bool => AdminAccess::organizationPermissions($userId, $org) !== [],
        );
        return $this->page(['organizations' => $organizations]);
    }

    public function overview(int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->authorize($id, 'overview');
            $actor = (int) auth()->id();
            $dashboard = (new OrganizationDashboard(db_connect()))->build(
                $org, $scope, AdminAccess::organizationAccess($actor, $org), $actor,
                $this->request->getGet(), new DateTimeImmutable(),
            );
        } catch (DomainException) {
            return $this->denied();
        }

        $section = 'overview';
        $groups = (new OrganizationNavigation())->overviewGroups($id, $permissions, (int) $org['tenant_id']);
        return $this->page(compact('org', 'section', 'permissions', 'dashboard', 'groups') + [
            'pageTitle' => 'Organization dashboard',
        ]);
    }

}
