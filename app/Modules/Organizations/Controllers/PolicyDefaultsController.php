<?php

namespace App\Modules\Organizations\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Attendance\Services\WorkingHoursPolicy;
use App\Modules\Employees\Services\EmployeeOnboardingProfile;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\PolicyDefaults;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

final class PolicyDefaultsController extends OrganizationController
{
    public function index(int $id, ?string $pageKind = null)
    {
        $filters = $this->request->getGet() ?? [];
        if ($pageKind !== null) {
            $filters['kind'] = $pageKind;
        }
        try {
            [$org, $scope, $permissions, $kind, $branchId, $allowedBranches] = $this->context($id, $filters, true);
            $db = db_connect();
            $model = new OrganizationReadModel($db);
            $branches = array_column(array_filter($model->branches($scope, $allowedBranches), static fn (array $row): bool => $row['archived_at'] === null), null, 'id');
            $branch = $branchId === null ? null : ($branches[$branchId] ?? throw new DomainException());
        } catch (DomainException) {
            return $this->denied();
        }

        $service = new PolicyDefaults($db);
        $today = $service->organizationToday($org, $branch);
        $requested = $this->request->getGet('date');
        $date = is_string($requested) && AttendanceDates::validDate($requested) ? $requested : $today;
        $revision = $service->revision($scope, $branchId, $kind, $date);
        $inherited = $branchId === null ? [] : $service->revision($scope, null, $kind, $date)['settings'];
        $settings = $revision['settings'];
        $revisionId = $revision['id'];
        $revisionDate = $revision['effective_date'];
        $dates = $service->effectiveDates($scope, $branchId, $kind);
        $leaveTypes = $kind === 'leave' ? (new LeaveTypeModel($db))->listForOrganization($scope, true) : [];
        $masters = $kind === 'work' ? $service->catalog($scope) : [];
        $assignmentLabels = EmployeeOnboardingProfile::ASSIGNMENTS;
        $defaultsPath = "organization/$id/settings/defaults/$kind";
        $effective = $settings + $inherited;
        $summary = [];
        $summaryKeys = [];
        $floatingAllowance = null;
        $hours = null;
        if ($kind === 'work') {
            foreach ($assignmentLabels as $key => $label) {
                $field = $key . '_id';
                $summary[$label] = $masters[$key][$effective[$field] ?? 0] ?? 'Unassigned';
                $summaryKeys[$label] = $field;
            }
            $summary['Late arrival grace period'] = ($effective['late_grace_minutes'] ?? 0) . ' min';
            $hours = WorkingHoursPolicy::editor($settings, $effective, $branchId !== null);
            $summary['Minimum working hours'] = $hours['summary'];
            $summaryKeys['Minimum working hours'] = 'minimum_hours';
            $summary['Monthly WFH allowance'] = empty($effective['wfh_monthly_half_days']) ? 'Requests disabled'
                : ($effective['wfh_monthly_half_days'] / 2) . ' days per employee';
            $summaryKeys += ['Late arrival grace period' => 'late_grace_minutes', 'Monthly WFH allowance' => 'wfh_monthly_half_days'];
        } else {
            $mode = $effective['leave_mode'] ?? 'all';
            $summary['Eligible leave types'] = match ($mode) {
                'none' => 'New requests disabled',
                'selected' => $this->leaveTypeNames($leaveTypes, $effective['leave_type_ids'] ?? []),
                default => 'All active types',
            };
            $summary['Maximum days per request'] = empty($effective['max_leave_days']) ? 'No limit' : $effective['max_leave_days'] . ' days';
            $limit = (int) ($effective['floating_holiday_limit'] ?? 0);
            $companyPermissions = AdminAccess::organizationAccess((int) auth()->id(), $org)['company'];
            $floatingAllowance = [
                'limit' => $limit,
                'source' => match (true) {
                    ! array_key_exists('floating_holiday_limit', $effective) => 'No allowance configured',
                    $branchId === null => 'Organization default',
                    array_key_exists('floating_holiday_limit', $settings) => 'Branch override',
                    default => 'Inherited from organization',
                },
                'optionsUrl' => in_array('floating_holidays', $permissions, true) || array_diff(['leave', 'leave_manage'], $companyPermissions) === []
                    ? site_url("organization/$id/leave/floating-holidays") : null,
            ];
            $probation = $effective['probation_leave'] ?? [];
            $summary['Leave types during probation'] = ($probation['mode'] ?? '') === 'selected'
                ? $this->leaveTypeNames($leaveTypes, $probation['type_ids'])
                : 'Same as regular eligibility';
            $summaryKeys = ['Eligible leave types' => 'leave_mode', 'Maximum days per request' => 'max_leave_days',
                'Leave types during probation' => 'probation_leave'];
        }
        $scopeName = $branch === null ? 'Whole organization' : plain_label($branch['name']);
        $scopeContext = ['Scope' => $scopeName, 'Settings on' => display_date($date)];
        $summarySources = [];
        $workTones = [];
        foreach ($summaryKeys as $label => $field) {
            $summarySources[$label] = match (true) {
                ! array_key_exists($field, $effective) => 'System default',
                $branchId === null => 'Organization default',
                array_key_exists($field, $settings) => 'Branch override',
                default => 'Inherited from organization',
            };
            if ($kind === 'work') {
                $workTones[$label] = match ($field) {
                    'minimum_hours', 'wfh_monthly_half_days' => empty($effective[$field]) ? 'disabled' : 'enabled',
                    'late_grace_minutes' => 'timing',
                    default => isset($masters[substr($field, 0, -3)][$effective[$field] ?? 0]) ? 'enabled' : 'missing',
                };
            }
        }

        $history = [];
        $resetUrl = site_url($defaultsPath);
        foreach ($dates as $savedDate) {
            $displayDate = display_date($savedDate);
            $status = $savedDate === $revisionDate ? ['badge' => 'Applies on selected date', 'active' => true] : '';
            if ($kind === 'work') {
                $status = match (true) {
                    $savedDate === $revisionDate => ['badge' => 'Applies on selected date', 'tone' => 'success'],
                    $savedDate > $date => ['badge' => 'After selected date', 'tone' => 'info'],
                    default => ['badge' => 'Earlier revision', 'tone' => 'neutral'],
                };
            }
            $history[] = [
                'name' => $displayDate,
                'cells' => [$status],
                'actions' => [[
                    'label' => 'View revision',
                    'ariaLabel' => 'View revision effective ' . $displayDate,
                    'href' => $resetUrl . '?' . http_build_query(['branch' => $branchId ?? 0, 'date' => $savedDate]),
                    'quiet' => true, 'compact' => true,
                ]],
            ];
        }
        $revisionCollection = [
            'key' => "$kind-default-revisions", 'heading' => 'Saved revisions', 'nameColumn' => 'Effective date',
            'columns' => ['Status'], 'rows' => $history, 'empty' => 'No saved revisions for this scope.',
            'meta' => RecordQuery::countLabel(count($history), count($history), 'revision', 'revisions'),
            'responsiveRows' => true,
        ];

        return $this->page(compact('org', 'permissions', 'kind', 'branchId', 'branches', 'today', 'date',
            'settings', 'hours', 'inherited', 'revisionId', 'revisionDate', 'leaveTypes', 'masters', 'assignmentLabels', 'defaultsPath',
            'summary', 'summarySources', 'summaryKeys', 'workTones', 'scopeContext', 'floatingAllowance', 'revisionCollection', 'resetUrl') + [
                'section' => 'settings', 'featureView' => 'App\Modules\Organizations\Views\org_policy_defaults',
                'policyRulesUrl' => $kind === 'leave' && array_diff(['leave', 'leave_manage'], $companyPermissions) === []
                    ? site_url("organization/$id/leave/policies") : null,
                'canUseCompanyScope' => $allowedBranches === null,
                'navigationKey' => $kind === 'leave' ? 'leave-defaults' : 'work-defaults',
                'activeFilterCount' => (int) ($branchId !== null) + (int) ($date !== $today),
                'filterContext' => $scopeName . ' · ' . display_date($date),
                'primaryRecordAction' => $date >= $today
                    ? ['label' => 'Edit defaults', 'href' => '#defaults-editor', 'editor' => true, 'icon' => 'edit'] : null,
            ]);
    }

    public function save(int $id, ?string $pageKind = null)
    {
        $input = $this->request->getPost() ?? [];
        if ($pageKind !== null) {
            $input['kind'] = $pageKind;
        }
        try {
            [$org, $scope, , $kind, $branch] = $this->context($id, $input);
        } catch (DomainException) {
            return $this->denied();
        }

        $requested = $input['effective_date'] ?? null;
        $query = ['branch' => $branch ?? 0];
        if (is_string($requested) && AttendanceDates::validDate($requested)) {
            $query['date'] = $requested;
        }
        $redirect = redirect()->to(site_url("organization/$id/settings/defaults/$kind") . '?' . http_build_query($query));
        try {
            (new PolicyDefaults(db_connect()))->save($org, $scope, (int) auth()->id(), $branch, $kind, $input);
            return $redirect->with('admin_notice', 'Defaults saved.');
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Defaults write failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to save the settings. Reload the page before retrying.');
        }
    }

    private function leaveTypeNames(array $types, array $ids): string
    {
        $selected = array_filter($types, static fn (array $type): bool => in_array((int) $type['id'], $ids, true));
        return implode(', ', array_column($selected, 'name')) ?: 'No active types selected';
    }

    private function context(int $id, array $input, bool $loadDefault = false): array
    {
        [$org, $scope, $permissions] = $this->authorize($id, ['settings', 'branch_defaults']);
        $kind = $input['kind'] ?? 'work';
        if (! in_array($kind, ['work', 'leave'], true)) {
            throw new DomainException('Organization access denied.');
        }
        $access = AdminAccess::organizationAccess((int) auth()->id(), $org);
        $required = $kind === 'leave' ? ['settings', 'leave_manage'] : ['settings'];
        $branches = array_diff($required, $access['company']) === [] ? null : AdminAccess::branchesFor($access, 'branch_defaults');
        $default = $loadDefault && $branches !== null ? ($branches[0] ?? 0) : 0;
        $branch = filter_var($input['branch'] ?? $default, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($branch === false) {
            throw new DomainException('Organization access denied.');
        }
        AdminAccess::requireBranch($branches, $branch);
        return [$org, $scope, $permissions, $kind, $branch === 0 ? null : $branch, $branches];
    }
}
