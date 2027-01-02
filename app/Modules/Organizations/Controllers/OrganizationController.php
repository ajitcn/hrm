<?php

namespace App\Modules\Organizations\Controllers;

use App\Controllers\BaseController;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Access\Services\ModuleActionAccess;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeOnboardingProfile;
use App\Modules\Employees\Services\WeeklyOffPattern;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Organizations\Services\OrganizationNavigation;
use App\Modules\Organizations\Services\SettingsNavigationPresenter;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeZone;
use DomainException;

abstract class OrganizationController extends BaseController
{
    private const PAGE_DESCRIPTIONS = [
        'branches' => 'Manage work locations, their time zones, and branch availability.',
        'branch-add' => 'Set up a work location for this organization.',
        'employees' => 'Manage employee records, assignments, and employment status.',
        'probation-reviews' => 'Review probation decisions and upcoming review dates.',
        'future-starters' => 'See employees with upcoming joining dates, including saved onboarding records.',
        'leavers' => 'See employees whose latest recorded employment outcome is exit.',
        'reporting-lines' => 'See the current employee reporting hierarchy.',
        'access-holders' => 'Review the current organization and branch access grants of linked employees.',
        'expiring-documents' => 'Review expired documents and documents due within 30 days.',
        'employee-bulk' => 'Preview changes to home branch, department, designation, manager, shift or weekly off.',
        'attendance' => 'Review clock-ins, clock-outs, and submitted work summaries.',
        'leave' => 'Review leave requests, balances, and the holiday calendar.',
        'users' => 'Invite users and manage access to this organization.',
        'roles' => 'Choose which parts of this organization each role can manage.',
        'masters' => 'Manage the catalog used for employee assignments.',
        'departments' => 'Manage the departments used to group employees.',
        'designations' => 'Manage the job titles available for employee assignments.',
        'shifts' => 'Configure the work hours used in employee schedules.',
        'weekly-off' => 'Define recurring days off for employee schedules.',
        'attendance-policies' => 'Manage the attendance policies assigned to employees.',
        'attendance-location' => 'Choose which branches require employees to be within a radius on Tap In and Tap Out.',
        'employee-attendance-locations' => 'Manage approved locations such as a home office for individual employees.',
        'leave-policies' => 'Manage the leave policies assigned to employees.',
        'settings' => 'Manage this organization’s general settings.',
        'work-defaults' => 'Set default schedules and attendance rules by organization or branch.',
        'leave-defaults' => 'Set leave eligibility and request limits by organization or branch.',
    ];

    protected function authorize(int $id, string|array $section): array
    {
        $actor = (int) auth()->id();
        $required = (array) $section;
        foreach (AdminAccess::organizations($actor) as $org) {
            if ((int) $org['id'] !== $id) {
                continue;
            }
            $access = AdminAccess::organizationAccess($actor, $org);
            $permissions = $access['permissions'];
            if ($section === AdminAccess::EMPLOYEE_VIEW) {
                $required = ['employees', AdminAccess::EMPLOYEE_VIEW, AdminAccess::EMPLOYEE_CREATE, AdminAccess::EMPLOYEE_UPDATE];
            }
            $branches = AdminAccess::branchesFor($access, $required);
            if ($permissions !== [] && ($section === 'overview' || $branches !== [])) {
                return [$org, ['company_id' => $id, 'tenant_id' => $org['tenant_id']], $permissions, $branches];
            }
        }
        throw new DomainException('Organization access denied.');
    }

    protected function authorizeAction(int $id, string $module, string $action, bool $legacy = true): array
    {
        return $this->authorize($id, ModuleActionAccess::permissions($module, $action, $legacy));
    }

    protected function saveSection(int $id, string $section, string|array|null $permission = null)
    {
        if (in_array($section, ['overview', 'attendance'], true)) {
            return $this->denied();
        }
        try {
            [$org, $scope, $permissions] = $this->authorize($id, $permission ?? $section);
        } catch (DomainException) {
            return $this->denied();
        }

        $redirect = redirect()->to($this->sectionLocation($id, $section));
        $admin = new Administration(db_connect());
        $actor = (int) auth()->id();
        try {
            $message = $this->saveFeature($admin, $actor, $org, $scope, $permissions, $section);
            return $redirect->with('admin_notice', $message);
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Organization save failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to save. Check for duplicate records or an account already assigned to an organization.');
        }
    }

    protected function sectionLocation(int $id, string $section): string
    {
        return site_url("organization/$id/$section");
    }

    protected function scopedRow(string $table, array $scope, ?int $id): array
    {
        $row = $id === null ? null : db_connect()->table($table)->where($scope + ['id' => $id])->get()->getRowArray();
        return $row ?? throw new DomainException('Select a record from this organization.');
    }

    protected function name(): string
    {
        $name = $this->input('name');
        if ($name === '' || mb_strlen($name) > 120) {
            throw new DomainException('Enter a name up to 120 characters.');
        }
        return $name;
    }

    protected function timezone(string $fallback = ''): string
    {
        $zone = $this->input('timezone') ?: $fallback;
        if (! in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new DomainException('Enter a valid time zone, such as Asia/Kolkata.');
        }
        return $zone;
    }

    protected function number(string $field): ?int
    {
        $value = $this->request->getPost($field);
        if ($value === null || $value === '') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new DomainException('Select a valid record.');
        }
        return $id;
    }

    protected function input(string $field): string
    {
        $value = $this->request->getPost($field);
        return is_string($value) ? trim($value) : '';
    }

    protected function denied()
    {
        return $this->response->setStatusCode(403)->setHeader('Cache-Control', 'no-store')->setBody('Organization access denied.');
    }

    protected function page(array $data)
    {
        helper('form');

        $page = [
            'pageTitle' => 'My organizations',
            'pageDescription' => 'Choose the organization you want to manage.',
            'pageActions' => [],
        ];
        if (! isset($data['org'], $data['permissions'], $data['section'])) {
            return $this->response->setHeader('Cache-Control', 'no-store')
                ->setBody(view('App\Modules\Organizations\Views\org_workspace', $page + $data, ['saveData' => false]));
        }

        $org = $data['org'];
        $section = $data['section'];
        $key = $data['navigationKey'] ?? $section;
        $navigation = new OrganizationNavigation();
        $access = AdminAccess::organizationAccess((int) auth()->id(), $org);
        $navigationData = $navigation->forOrganization(
            (int) $org['id'], $access['permissions'], $key, (int) $org['tenant_id'], $access['company'],
            $data['payrollMenuMonth'] ?? null,
        );
        $workspaceGroup = $navigationData['workspaceGroup'];
        $settingsNavigation = (new SettingsNavigationPresenter())->prepare($navigationData['configuration'], $key);
        $hasEmployeeRecord = (new EmployeeModel())->activeForAccount((int) auth()->id()) !== null;
        $page = [
            'org' => $org,
            'organizationBase' => $navigationData['base'],
            'organizationMenu' => $navigation->menu($navigationData, $org['name'], $hasEmployeeRecord),
            'pageTitle' => $data['pageTitle'] ?? $navigationData['title'] ?? Organization::SECTIONS[$section],
            'pageDescription' => $settingsNavigation['description'] ?? $data['pageDescription'] ?? self::PAGE_DESCRIPTIONS[$key] ?? '',
            'pageActions' => $this->pageActions($key, $navigationData['base'], $data),
            'workspaceClass' => $data['workspaceClass'] ?? $workspaceGroup['class'] ?? '',
            'workspaceTabs' => $data['workspaceTabs'] ?? $workspaceGroup['tabs'] ?? [],
            'workspaceTabsLabel' => $workspaceGroup['label'] ?? 'Payroll pages',
            'settingsNavigation' => $settingsNavigation,
        ];
        $module = match ($section) {
            'employees' => 'Employees',
            'attendance' => 'Attendance',
            'planner' => 'Planner',
            default => 'Organizations',
        };
        $data['base'] = 'organization/' . $org['id'];
        $data['action'] = $data['base'] . '/' . $section;
        $page['featureView'] = $data['featureView'] ?? "App\\Modules\\$module\\Views\\org_$section";
        $page['featureData'] = $data;

        return $this->response->setHeader('Cache-Control', 'no-store')
            ->setBody(view('App\Modules\Organizations\Views\org_workspace', $page, ['saveData' => false]));
    }

    private function pageActions(string $key, string $base, array $data): array
    {
        if (isset($data['primaryRecordAction'])) {
            return [$data['primaryRecordAction'], ...($data['secondaryRecordActions'] ?? [])];
        }
        $action = match ($key) {
            'branches' => ModuleActionAccess::allows($data['permissions'], 'branches', 'create')
                ? ['label' => 'Add branch', 'href' => '#branch-form', 'icon' => 'plus', 'editor' => true] : null,
            'branch-add' => ['label' => 'Branch directory', 'href' => "$base/branches", 'quiet' => true],
            'employees' => isset($data['featureView']) || ! AdminAccess::canCreateEmployees($data['permissions']) ? null
                : ['label' => 'Add employee', 'href' => '#record-form', 'icon' => 'plus', 'editor' => true],
            'users' => ['label' => 'Invite user', 'href' => '#record-form', 'icon' => 'plus', 'editor' => true],
            'overview' => AdminAccess::canCreateEmployees($data['permissions'])
                ? ['label' => 'Add employee', 'href' => "$base/employees#record-form", 'icon' => 'plus']
                : null,
            default => null,
        };
        return $action === null ? [] : [$action];
    }

    protected function catalog(Administration $admin, int $actor, array $scope, string $section): string
    {
        $kind = $section === 'roles' ? 'role' : $this->input('kind');
        $types = ['department' => 'Department', 'designation' => 'Designation', 'document' => 'Document category'] + EmployeeOnboardingProfile::ASSIGNMENTS;
        if (! in_array($kind, $section === 'roles' ? ['role'] : array_keys($types), true)) {
            throw new DomainException('Select a valid master type.');
        }
        $id = $this->number('id');
        $before = $id === null ? null : $this->scopedRow('hr_org_catalog', $scope + ['kind' => $kind], $id);
        $requested = $this->request->getPost('permissions');
        $permissions = [];
        if ($kind === 'role' && is_array($requested)) {
            $permissions = array_values(array_intersect(AdminAccess::rolePermissions(), array_filter($requested, 'is_string')));
        }
        if ($kind === 'role' && $permissions === []) {
            throw new DomainException('Select at least one permission.');
        }
        $details = isset(EmployeeOnboardingProfile::ASSIGNMENTS[$kind])
            ? EmployeeOnboardingProfile::masterDetails($kind, $this->request->getPost()) : null;
        if ($kind === 'weekly_off' && $before !== null
            && WeeklyOffPattern::isPreset($before['details']) !== WeeklyOffPattern::isPreset($details)) {
            throw new DomainException('Create a separate weekly-off pattern and assign it to the intended employees.');
        }
        $admin->saveCatalogEntry($actor, $kind, $scope, $before, $scope + [
            'kind' => $kind, 'name' => $this->name(), 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'details' => $details,
        ]);
        return ($types[$kind] ?? 'Role') . ' saved.';
    }

}
