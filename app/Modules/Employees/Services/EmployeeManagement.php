<?php

namespace App\Modules\Employees\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Employees\Models\EmployeeScheduleModel;
use App\Modules\Leave\Services\OpeningLeave;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Organizations\Services\ContractedHours;
use App\Modules\Organizations\Services\EmploymentTypes;
use App\Modules\Organizations\Services\PolicyDefaults;
use CodeIgniter\Database\BaseConnection;
use DomainException;

/** Coordinates employee changes after organization access has been resolved. */
final class EmployeeManagement
{
    private EmployeeModel $employees;
    private EmployeeOnboardingModel $drafts;

    public function __construct(
        private BaseConnection $db,
        private array $input,
        private ?array $employeeBranches = null,
        private ?array $access = null,
    )
    {
        $this->employees = new EmployeeModel($db);
        $this->drafts = new EmployeeOnboardingModel($db);
    }

    public function save(Administration $admin, int $actor, array $scope, array $permissions): array
    {
        if ($this->access !== null) {
            $permissions = $this->recordPermissions($scope);
        }
        if (array_key_exists('opening_leave', $this->input) && ! OpeningLeave::canManage($permissions)) {
            throw new DomainException('You need leave setup permission for this employee to adjust opening balances.');
        }
        if (! in_array('employees', $permissions, true)) {
            $operation = $this->input('action');
            if ($operation !== '' && $operation !== 'edit-draft') {
                throw new DomainException('Full Employee administration is required for this action.');
            }
            // Decide from the submitted record ID and operation, even when saving through the directory endpoint.
            $updating = $operation === 'edit-draft' || $this->number('id') !== null;
            if ($updating && ! AdminAccess::canUpdateEmployees($permissions)) {
                throw new DomainException('Employee Update permission is required.');
            }
            if (! $updating && ! AdminAccess::canCreateEmployees($permissions)) {
                throw new DomainException('Employee Create permission is required.');
            }
            if ($this->number('user_id') !== null || ($this->input['monthly_salary'] ?? '') !== '' || ($this->input['salary_month'] ?? '') !== '') {
                throw new DomainException('Full Employee administration is required to link accounts or enter starting salary.');
            }
        }
        if (in_array($this->input('action'), ['salary-details', 'deduction-plan', 'cancel-deduction', 'approve-deduction', 'close-deduction'], true)) {
            if (! in_array('payroll_inputs', $permissions, true)) {
                throw new DomainException('You need permission to manage payroll inputs.');
            }
            $employee = $this->employees->requireInOrganization($scope, $this->number('id'), branches: $this->employeeBranches);
            $company = $this->scopedRow(
                'hr_companies',
                ['tenant_id' => $scope['tenant_id']],
                (int) $scope['company_id'],
            );
            $context = $scope + [
                'employee_id' => $employee['id'],
                'branch_id' => $employee['branch_id'],
            ];
            if ($this->input('action') === 'salary-details') {
                (new EmployeeSalary($this->db))->record($admin, $actor, $context, $company['currency'], $this->input);
                return ['message' => 'Monthly salary details saved.'];
            }
            $service = new EmployeeDeductionPlan($this->db);
            if ($this->input('action') === 'cancel-deduction') {
                $service->cancel($admin, $actor, $context, $this->number('plan_id'), $this->input('reason'));
                return ['message' => 'Deduction plan cancelled.'];
            }
            if (in_array($this->input('action'), ['approve-deduction', 'close-deduction'], true)) {
                $status = $this->input('action') === 'approve-deduction' ? 'approved' : 'closed';
                $service->changeStatus($admin, $actor, $context, $company, $this->number('plan_id'), $status);
                return ['message' => "Deduction plan marked $status."];
            }
            if (! $employee['active']) {
                throw new DomainException('Select an active employee for a new deduction.');
            }
            $service->create($admin, $actor, $context, $company, $this->input);
            return ['message' => 'Deduction plan saved.'];
        }
        if (in_array($this->input('action'), ['schedule', 'schedule-draft'], true)) {
            $onboarding = $this->input('action') === 'schedule-draft';
            $id = $this->number('id');
            $employee = $onboarding
                ? $this->drafts->requirePending($scope, $id, $this->employeeBranches)
                : $this->employees->requireInOrganization($scope, $id, true, $this->employeeBranches);
            $branch = $this->scopedRow('hr_branches', $scope + ['archived_at' => null], (int) $employee['branch_id']);
            $assignments = [];
            foreach (EmployeeOnboardingProfile::ASSIGNMENTS as $kind => $label) {
                $id = $this->number($kind . '_id');
                $master = $id === null ? null : $this->scopedRow('hr_org_catalog', $scope + ['kind' => $kind], $id);
                $assignments[$kind] = $master === null
                    ? null
                    : array_intersect_key($master, array_flip(['id', 'name', 'details']));
            }
            (new EmployeeSchedule($this->db, $onboarding))->add(
                $admin,
                $actor,
                $employee,
                $branch['timezone'],
                $this->input('effective_date'),
                $assignments,
                $this->input('reason'),
            );
            return ['message' => 'Dated work assignment saved.'];
        }
        if (in_array($this->input('action'), ['invite', 'cancel-invitation'], true)) {
            if (! AdminAccess::canInviteEmployees($permissions)) {
                throw new DomainException('You need access to manage invitations.');
            }
            $draft = $this->drafts->requirePending($scope, $this->number('draft_id'), $this->employeeBranches);
            if ($this->input('action') === 'cancel-invitation') {
                $invite = $this->number('invite_id');
                if ($invite === null || $invite !== (int) $draft['invite_id']) {
                    throw new DomainException('The invitation changed. Reload the employee record before cancelling it.');
                }
                $admin->revoke($actor, 'hr_invites', $invite, $scope + [
                    'branch_id' => $draft['branch_id'], 'onboarding_id' => $draft['id'], 'role' => 'employee',
                ]);
                return ['message' => 'Employee invitation cancelled.'];
            }
            $code = $admin->invite(
                $actor,
                (int) $scope['company_id'],
                (int) $draft['branch_id'],
                'employee',
                $draft['email'],
                (int) $draft['id'],
            );
            return ['message' => 'Employee invitation created.', 'invite_code' => $code];
        }
        $id = $this->number('id');
        $before = $id === null ? null : $this->employees->requireInOrganization($scope, $id, branches: $this->employeeBranches);
        if ($before !== null && array_key_exists('opening_leave', $this->input)) {
            throw new DomainException('Use Employee balances to adjust leave for a linked employee.');
        }
        $draftBefore = $this->input('action') === 'edit-draft'
            ? $this->drafts->requirePending($scope, $this->number('draft_id'), $this->employeeBranches)
            : null;
        $salary = null;
        if (($this->input['monthly_salary'] ?? '') !== '' || ($this->input['salary_month'] ?? '') !== '') {
            if (! in_array('payroll_inputs', $permissions, true)) {
                throw new DomainException('You need permission to manage payroll inputs.');
            }
            if ($before !== null) {
                throw new DomainException('Use Salary Structure to add a salary version for an existing employee.');
            }
            $company = $this->scopedRow('hr_companies', ['tenant_id' => $scope['tenant_id']], (int) $scope['company_id']);
            $salary = EmployeeSalary::details($company['currency'], $this->input);
        }
        $userId = $before === null ? $this->number('user_id') : (int) $before['user_id'];
        if ($draftBefore !== null && $userId !== null) {
            throw new DomainException('Use the pending employee’s invitation to link their account.');
        }
        $branch = $this->scopedRow('hr_branches', $scope, $this->number('branch_id'));
        AdminAccess::requireBranch($this->employeeBranches, (int) $branch['id']);
        if ($branch['archived_at'] !== null) {
            throw new DomainException('Select an active branch.');
        }
        if ($before === null && $userId !== null) {
            $grants = $this->db->table('hr_access_grants')->where($scope + ['user_id' => $userId, 'revoked_at' => null])
                ->groupStart()->where('branch_id', null)->orWhere('branch_id', $branch['id'])->groupEnd();
            if ($this->employeeBranches !== null) {
                $grants->where('branch_id', $branch['id']);
            }
            if (! $grants->countAllResults()) {
                throw new DomainException('Choose a user with active access to the selected branch.');
            }
        }
        $profile = null;
        if (isset($this->input['first_name'])) {
            $profile = EmployeeOnboardingProfile::fromInput($this->input);
        }
        $name = $profile === null ? $this->name() : implode(' ', array_filter([
            $profile['first_name'], $profile['middle_name'], $profile['last_name'],
        ], static fn (string $part): bool => $part !== ''));
        if (mb_strlen($name) > 120) {
            throw new DomainException('The full employee name must be at most 120 characters.');
        }
        $values = $scope + [
            'name' => $name, 'user_id' => $userId, 'branch_id' => $branch['id'],
            'active' => isset($this->input['active'])
                ? (int) ($this->input('active') === '1')
                : (int) ($before['active'] ?? 0),
        ];
        if (isset($this->input['manager_id']) && $this->input['manager_id'] !== 'keep') {
            $values['manager_id'] = $this->number('manager_id');
        }
        if ($profile !== null) {
            $values['onboarding_profile'] = json_encode($profile, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        $newEmployee = $before === null && $draftBefore === null;
        $defaults = $newEmployee ? (new PolicyDefaults($this->db))->assignments($scope, $branch, $profile['start_date'] ?? '') : [];
        foreach (array_merge(['department', 'designation'], array_keys(EmployeeOnboardingProfile::ASSIGNMENTS)) as $kind) {
            $field = $kind . '_id';
            if (isset(EmployeeOnboardingProfile::ASSIGNMENTS[$kind])) {
                $selected = $this->input[$field] ?? null;
                if ($newEmployee && ($selected === null || $selected === 'default')) {
                    $values[$field] = $defaults[$field] ?? null;
                    continue;
                }
                if ($selected === null) {
                    continue;
                }
            }
            $masterId = $this->number($field);
            if ($masterId !== null) {
                $master = $this->scopedRow('hr_org_catalog', $scope + ['kind' => $kind], $masterId);
                if ($kind === 'weekly_off' && WeeklyOffPattern::isPreset($master['details'])) {
                    throw new DomainException('Assign this weekly-off pattern through the employee’s dated Work schedule.');
                }
                if ($kind === 'shift' && $masterId !== (int) ($before['shift_id'] ?? $draftBefore['shift_id'] ?? 0)) {
                    AttendanceDates::requireSameDayShift($master['details'] ?? '');
                }
            }
            $values[$field] = $masterId;
        }
        if ($before === null && $userId === null) {
            $email = strtolower($this->input('email'));
            if (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new DomainException('Enter a valid employee email.');
            }
            unset($values['user_id'], $values['active']);
            $values['email'] = $email;
            if ($draftBefore === null) {
                $this->saveRecord($admin, $actor, 'employee_onboarding', $scope + ['branch_id' => $branch['id']], null, $values, $salary);
            } else {
                $draftId = (int) $draftBefore['id'];
                $expectedBranch = (int) $draftBefore['branch_id'];
                $admin->write(function () use ($admin, $actor, $scope, $values, $draftId, $expectedBranch, $salary): void {
                    $db = $this->db;
                    (new OrganizationReadModel($db))->lock($scope);
                    $current = $this->drafts->lockPending($scope, $draftId);
                    AdminAccess::requireBranch($this->employeeBranches, (int) $current['branch_id']);
                    if ((int) $current['branch_id'] !== $expectedBranch) {
                        throw new DomainException('The employee’s branch changed. Refresh and try again.');
                    }
                    $this->validateManagerChange($scope, $values['manager_id'] ?? null, $current, null);
                    $inviteId = $current['invite_id'] === null ? null : (int) $current['invite_id'];
                    $pending = $inviteId !== null && $db->table('hr_invites')->where($scope + [
                        'id' => $inviteId, 'onboarding_id' => $draftId, 'accepted_at' => null,
                        'revoked_at' => null, 'expires_at >' => Administration::now(),
                    ])->countAllResults() > 0;
                    $branchChanged = (int) $values['branch_id'] !== (int) $current['branch_id'];
                    if ($pending && ($branchChanged || $values['email'] !== $current['email'])) {
                        throw new DomainException('Cancel the pending invitation before changing the work email or branch.');
                    }
                    if ($branchChanged && (new EmployeeScheduleModel($db, onboarding: true))
                        ->latestForEmployee($scope + ['onboarding_id' => $draftId]) !== null) {
                        throw new DomainException('The branch is fixed while this onboarding record has dated work assignments.');
                    }
                    $values = $this->preserveOmittedProfileFields($values, $current);
                    $values = $this->applyEmploymentOptions($scope, $values, $current);
                    if (array_key_exists('opening_leave', $this->input)) {
                        $previousOpening = OpeningLeave::decode($current['opening_leave_snapshot']);
                        $opening = (new OpeningLeave($db))->snapshot(
                            $scope + ['branch_id' => $values['branch_id']], $actor, $this->input['opening_leave'], $previousOpening,
                        );
                        $values['opening_leave_snapshot'] = json_encode($opening, JSON_THROW_ON_ERROR);
                        if ($opening !== $previousOpening) {
                            $admin->record($actor, 'employee_onboarding.opening_leave_updated', $draftId,
                                $scope + ['branch_id' => $values['branch_id']], ['units' => $previousOpening['units'] ?? []],
                                ['units' => $opening['units'] ?? []]);
                        }
                    }
                    $this->drafts->updatePending($scope, $draftId, $inviteId, $values, $pending);
                    $this->auditContractedHours($admin, $actor, $scope + ['branch_id' => $values['branch_id']], $draftId, $current, $values);
                    $this->saveEmployeeNumber($admin, $actor, $scope + ['branch_id' => $values['branch_id']], $draftId, true);
                    if ($salary !== null) {
                        (new EmployeeOnboardingSalary($db))->save($admin, $actor, $scope + ['branch_id' => $values['branch_id']], $draftId, $salary);
                    }
                    $beforeAudit = array_intersect_key($current, $values);
                    $afterAudit = $values;
                    unset($beforeAudit['email'], $afterAudit['email'], $beforeAudit['onboarding_profile'], $afterAudit['onboarding_profile'],
                        $beforeAudit['opening_leave_snapshot'], $afterAudit['opening_leave_snapshot']);
                    $admin->record($actor, 'employee_onboarding.updated', $draftId, $scope + ['branch_id' => $values['branch_id']], $beforeAudit, $afterAudit);
                });
            }
            return ['message' => 'Employee details saved. You can now create their invitation.'];
        }
        $this->saveRecord($admin, $actor, 'employee', $scope + ['branch_id' => $branch['id']], $before, $values, $salary);
        return ['message' => 'Employee saved.'];
    }

    private function recordPermissions(array $scope): array
    {
        $action = $this->input('action');
        $id = $this->number('id');
        $owner = match ($action) {
            'invite', 'cancel-invitation', 'edit-draft' => $this->drafts->requirePending($scope, $this->number('draft_id'), $this->employeeBranches),
            'schedule-draft' => $this->drafts->requirePending($scope, $id, $this->employeeBranches),
            default => $id === null ? null : $this->employees->requireInOrganization($scope, $id, branches: $this->employeeBranches),
        };
        $target = in_array($action, ['', 'edit-draft'], true) ? $this->number('branch_id') : null;
        $origin = $owner === null ? $target : (int) $owner['branch_id'];
        $permissions = AdminAccess::permissionsForBranch($this->access, $origin ?? 0);
        if ($target !== null && $target !== $origin) {
            $permissions = array_values(array_intersect($permissions, AdminAccess::permissionsForBranch($this->access, $target)));
        }
        return $permissions;
    }

    private function saveRecord(Administration $admin, int $actor, string $kind, array $scope, ?array $before, array $values, ?array $salary): void
    {
        $admin->write(function () use ($admin, $actor, $kind, $scope, $before, $values, $salary): void {
            $db = $this->db;
            if ($before === null && $kind === 'employee' && ! empty($values['active'])) {
                (new \App\Modules\Platform\Services\TenantEntitlements($db))->requireSeat((int) $scope['tenant_id']);
            }
            $history = new EmployeeHistoryModel($db);
            $organizations = new OrganizationReadModel($db);
            // Serialize employee numbers, current employment options and reporting assignments in company-first order.
            $organizations->lock($scope);
            $opening = [];
            if ($before === null) {
                $this->validateManagerChange($scope, $values['manager_id'] ?? null, null, null);
                $values = $this->applyEmploymentOptions($scope, $values);
                $model = $kind === 'employee' ? $this->employees : $this->drafts;
                $opening = (new OpeningLeave($db))->snapshot($scope, $actor, $this->input['opening_leave'] ?? null);
                if ($kind === 'employee_onboarding') {
                    $values['opening_leave_snapshot'] = json_encode($opening, JSON_THROW_ON_ERROR);
                }
                $id = (int) $model->insert($values);
                if ($kind === 'employee_onboarding' && $opening['units'] !== []) {
                    $admin->record($actor, 'employee_onboarding.opening_leave_set', $id, $scope, null, ['units' => $opening['units']]);
                }
                if ($salary !== null) {
                    if ($kind === 'employee') {
                        (new EmployeeSalary($db))->insertVersion($admin, $actor, $scope + ['employee_id' => $id], $salary);
                    } else {
                        (new EmployeeOnboardingSalary($db))->save($admin, $actor, $scope, $id, $salary);
                    }
                }
            } else {
                $id = (int) $before['id'];
                $before = $this->employees->lockAtExpectedBranch(['branch_id' => $before['branch_id']] + $scope, $id);
                $this->validateManagerChange($scope, $values['manager_id'] ?? null, $before, $id);
                if (array_key_exists('active', $values) && (int) $values['active'] !== (int) $before['active']) {
                    throw new DomainException('Use Employment lifecycle to change employee status.');
                }
                if (isset($values['onboarding_profile']) && $history->latestProbationReview($before) !== null) {
                    $oldProfile = json_decode($before['onboarding_profile'], true, flags: JSON_THROW_ON_ERROR);
                    $newProfile = json_decode($values['onboarding_profile'], true, flags: JSON_THROW_ON_ERROR);
                    foreach (['start_date', 'probation_unit', 'probation_length', 'probation_review_date'] as $field) {
                        if (($oldProfile[$field] ?? null) !== ($newProfile[$field] ?? null)) {
                            throw new DomainException('Joining date and original probation terms are locked after a review.');
                        }
                    }
                }
                $values = $this->preserveOmittedProfileFields($values, $before);
                $values = $this->applyEmploymentOptions($scope, $values, $before);
                $values = $this->applyWorkEmail($admin, $actor, $scope, $before, $values);
                $this->employees->updateInOrganization($scope, $id, $values);
            }
            $this->saveEmployeeNumber($admin, $actor, $scope, $id, $kind === 'employee_onboarding');
            if ($kind === 'employee') {
                $employee = $this->employees->requireInOrganization($scope, $id);
                $branch = $admin->row('hr_branches', (int) $employee['branch_id']);
                $today = new \DateTimeImmutable('now', new \DateTimeZone($branch['timezone']));
                $date = $today->format('Y-m-d');
                if ($before === null) {
                    (new OpeningLeave($db))->post($admin, $employee, $opening, $date);
                }
                $history->assignmentChanges($employee, $before, $actor, $date);
                if ($before !== null) {
                    $this->auditContractedHours($admin, $actor, $scope, $id, $before, $values, $date);
                }
            }
            $auditValues = $values;
            unset($auditValues['onboarding_profile'], $before['onboarding_profile'], $auditValues['opening_leave_snapshot']);
            if ($kind === 'employee_onboarding') {
                unset($auditValues['email']);
            }
            $admin->record($actor, $kind . ($before === null ? '.created' : '.updated'), $id, $scope, $before, $auditValues);
        });
    }

    private function applyEmploymentOptions(array $scope, array $values, ?array $before = null): array
    {
        if ($before !== null && ! isset($values['onboarding_profile']) && ! isset($this->input['contracted_hours_option'])) {
            return $values;
        }
        $organization = (new OrganizationReadModel($this->db))->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id'])
            ?? throw new DomainException('Select an active organization.');
        $previous = json_decode($before['onboarding_profile'] ?? '{}', true) ?: [];
        $profile = json_decode($values['onboarding_profile'] ?? '{}', true, flags: JSON_THROW_ON_ERROR) + $previous;
        $type = $profile['employment_type'] ?? '';
        if ($type !== '' && $type !== ($previous['employment_type'] ?? '')
            && ! in_array($type, EmploymentTypes::options($organization), true)) {
            throw new DomainException('Choose an employment type from General settings.');
        }
        $selection = $this->input['contracted_hours_option'] ?? ($before === null ? 'default' : 'keep');
        $hours = match ($selection) {
            'default' => ContractedHours::fromOrganization($organization),
            'keep' => $previous['contracted_hours'] ?? '',
            'none' => '',
            default => $this->configuredHours($organization, $selection),
        };
        if ($hours !== '' || array_key_exists('contracted_hours', $previous)) {
            $profile['contracted_hours'] = $hours;
        }
        if ($profile !== []) {
            $values['onboarding_profile'] = json_encode($profile, JSON_THROW_ON_ERROR);
        }
        return $values;
    }

    private function applyWorkEmail(Administration $admin, int $actor, array $scope, array $before, array $values): array
    {
        if (! array_key_exists('work_email', $this->input)) {
            return $values;
        }
        $input = $this->input['work_email'];
        $email = is_string($input) ? trim($input) : null;
        if ($email === null || ($email !== '' && (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)))) {
            throw new DomainException('Enter a valid work email address.');
        }

        $previous = json_decode($before['onboarding_profile'] ?? '{}', true) ?: [];
        // A prefilled account address should not become a contact override when the form is saved.
        if ($email !== '' && empty($previous['work_email'])
            && $email === auth()->getProvider()->findById((int) $before['user_id'])?->email) {
            return $values;
        }
        if ($email === ($previous['work_email'] ?? '')) {
            return $values;
        }

        // Keep organization contact data separate from the shared account and its sign-in identity.
        $profile = json_decode($values['onboarding_profile'] ?? '{}', true, flags: JSON_THROW_ON_ERROR) + $previous;
        if ($email === '') {
            unset($profile['work_email']);
        } else {
            $profile['work_email'] = $email;
        }
        $values['onboarding_profile'] = json_encode($profile, JSON_THROW_ON_ERROR);
        $admin->record(
            $actor, 'employee.work_email_changed', (int) $before['id'], $scope,
            ['contact_override' => ! empty($previous['work_email'])], ['contact_override' => $email !== ''],
        );

        return $values;
    }

    private function configuredHours(array $organization, mixed $selection): string
    {
        if (! in_array($selection, ContractedHours::options($organization), true)) {
            throw new DomainException('Choose contracted hours from General settings.');
        }
        return $selection;
    }

    private function auditContractedHours(Administration $admin, int $actor, array $scope, int $id, array $before, array $values, ?string $date = null): void
    {
        if (! isset($values['onboarding_profile'])) {
            return;
        }
        $old = (json_decode($before['onboarding_profile'] ?? '{}', true) ?: [])['contracted_hours'] ?? '';
        $new = json_decode($values['onboarding_profile'], true, flags: JSON_THROW_ON_ERROR)['contracted_hours'] ?? '';
        if ($old === $new) {
            return;
        }
        $action = $date === null ? 'employee_onboarding.contracted_hours_updated' : 'employee.contracted_hours_updated';
        $admin->record($actor, $action, $id, $scope, ['hours' => $old], ['hours' => $new, 'reason' => 'Employee job details updated']);
        if ($date !== null) {
            (new EmployeeHistoryModel($this->db))->append($before, $actor, 'contracted_hours_changed', $date, ['from' => $old, 'to' => $new]);
        }
    }

    private function validateManagerChange(array $scope, ?int $managerId, ?array $before, ?int $employeeId): void
    {
        if ($managerId === null || $managerId === (int) ($before['manager_id'] ?? 0)) {
            return;
        }
        if ($this->employeeBranches !== null) {
            $this->employees->requireInOrganization($scope, $managerId, true, $this->employeeBranches);
        }
        (new ReportingLine($this->employees->reportingAssignments($scope)))->validateManager($employeeId, $managerId);
    }

    private function preserveOmittedProfileFields(array $values, array $existing): array
    {
        if (! isset($values['onboarding_profile'], $existing['onboarding_profile'])) {
            return $values;
        }
        $preserved = array_diff_key(EmployeeOnboardingProfile::EMERGENCY_FIELDS + ['employment_type' => true], $this->input);
        $profile = json_decode($values['onboarding_profile'], true, flags: JSON_THROW_ON_ERROR);
        $saved = json_decode($existing['onboarding_profile'], true) ?: [];
        $values['onboarding_profile'] = json_encode(array_replace($profile, array_intersect_key($saved, $preserved)), JSON_THROW_ON_ERROR);

        return $values;
    }

    private function saveEmployeeNumber(Administration $admin, int $actor, array $scope, int $id, bool $draft): void
    {
        (new EmployeeNumber($this->db))->save($admin, $actor, $scope, $id, $draft, $this->input['employee_number'] ?? '');
    }

    private function scopedRow(string $table, array $scope, ?int $id): array
    {
        $row = $id === null ? null : $this->db->table($table)->where($scope + ['id' => $id])->get()->getRowArray();
        return $row ?? throw new DomainException('Select a record from this organization.');
    }

    private function name(): string
    {
        $name = $this->input('name');
        if ($name === '' || mb_strlen($name) > 120) {
            throw new DomainException('Enter a name up to 120 characters.');
        }
        return $name;
    }

    private function number(string $field): ?int
    {
        $value = $this->input[$field] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new DomainException('Select a valid record.');
        }
        return $id;
    }

    private function input(string $field): string
    {
        $value = $this->input[$field] ?? null;
        return is_string($value) ? trim($value) : '';
    }
}
