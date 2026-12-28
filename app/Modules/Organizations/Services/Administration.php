<?php

namespace App\Modules\Organizations\Services;

use App\Modules\Access\Models\OrganizationGrantModel;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeDocumentModel;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeNumberModel;
use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Employees\Models\EmployeeScheduleModel;

use App\Modules\Employees\Services\EmployeeNumber;
use App\Modules\Employees\Services\EmployeeOnboardingProfile;
use App\Modules\Employees\Services\EmployeeOnboardingSalary;
use App\Modules\Leave\Services\OpeningLeave;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Models\OrganizationCatalogModel;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Entities\User;
use DomainException;
use RuntimeException;
use Throwable;

final class Administration
{
    public function __construct(private BaseConnection $db)
    {
    }

    public static function now(): string
    {
        return gmdate('Y-m-d\\TH:i:s\\Z');
    }

    public static function grantTimestamp(): string
    {
        // Four fractional digits fit the existing 25-character grant revision field.
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return $now->format('Y-m-d\TH:i:s.') . substr($now->format('u'), 0, 4) . 'Z';
    }

    public function saveCatalogEntry(int $actor, string $kind, array $scope, ?array $before, array $values): void
    {
        $this->write(function () use ($actor, $kind, $scope, $before, $values): void {
            $id = (new OrganizationCatalogModel($this->db))->storeEntry(
                $scope,
                $kind,
                $before === null ? null : (int) $before['id'],
                $values,
            );
            $action = $kind . ($before === null ? '.created' : '.updated');
            $this->record($actor, $action, $id, $scope, $before, $values);
        });
    }

    public function write(callable $operation): mixed
    {
        if (! $this->db->transException(true)->transBegin()) {
            throw new RuntimeException('Unable to start administration change.');
        }
        try {
            $result = $operation();
            if (! $this->db->transStatus() || ! $this->db->transCommit()) {
                throw new RuntimeException('Unable to save administration change.');
            }
            return $result;
        } catch (Throwable $error) {
            $this->db->transRollback();
            throw $error;
        }
    }

    public function record(int $actor, string $action, int $subject, array $scope, ?array $before, ?array $after): void
    {
        $this->db->table('hr_admin_audit')->insert([
            'actor_id' => $actor, 'action' => $action, 'subject_id' => $subject,
            'tenant_id' => $scope['tenant_id'] ?? null, 'company_id' => $scope['company_id'] ?? null,
            'branch_id' => $scope['branch_id'] ?? null, 'occurred_at' => self::now(),
            'before_json' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_json' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
        ]);
    }

    public function row(string $table, int $id): array
    {
        return $this->db->table($table)->where('id', $id)->get()->getRowArray()
            ?? throw new DomainException('The selected record could not be found.');
    }

    public function scope(int $companyId, ?int $branchId): array
    {
        $company = $this->row('hr_companies', $companyId);
        if ($company['archived_at'] !== null) {
            throw new DomainException('Select an active company.');
        }
        if ($branchId !== null) {
            $branch = $this->db->table('hr_branches')->where([
                'id' => $branchId, 'tenant_id' => $company['tenant_id'], 'company_id' => $companyId,
                'archived_at' => null,
            ])->get()->getRowArray();
            if ($branch === null) {
                throw new DomainException('Select an active branch within this company.');
            }
        }
        return ['tenant_id' => $company['tenant_id'], 'company_id' => $companyId, 'branch_id' => $branchId];
    }

    public function saveOrganization(int $actor, string $kind, ?int $id, array $values): void
    {
        $table = match ($kind) {
            'tenant' => 'hr_tenants', 'company' => 'hr_companies', 'branch' => 'hr_branches',
        };
        $this->write(function () use ($actor, $kind, $table, $id, $values): void {
            $before = $id === null ? null : $this->row($table, $id);
            if ($before !== null) {
                unset($values['tenant_id'], $values['company_id']);
                $this->db->table($table)->where('id', $id)->update($values);
            } else {
                if ($kind === 'company') {
                    $this->row('hr_tenants', $values['tenant_id']);
                } elseif ($kind === 'branch') {
                    $scope = $this->scope($values['company_id'], null);
                    $values['tenant_id'] = $scope['tenant_id'];
                }
                $this->db->table($table)->insert($values);
                $id = (int) $this->db->insertID();
            }
            $after = $this->row($table, $id);
            $scope = match ($kind) {
                'tenant' => ['tenant_id' => $id],
                'company' => ['tenant_id' => $after['tenant_id'], 'company_id' => $id],
                'branch' => ['tenant_id' => $after['tenant_id'], 'company_id' => $after['company_id'], 'branch_id' => $id],
            };
            $event = $before === null ? 'created' : 'updated';
            if (array_key_exists('archived_at', $values)) {
                $event = $values['archived_at'] === null ? 'restored' : 'archived';
            }
            if ($kind === 'branch') {
                // Keep full addresses and share tokens out of the general administration audit.
                foreach (['address', 'google_maps_url'] as $field) {
                    if ($before !== null) {
                        $before[$field . '_set'] = ! empty($before[$field]);
                        unset($before[$field]);
                    }
                    $after[$field . '_set'] = ! empty($after[$field]);
                    unset($after[$field]);
                }
            }
            $this->record($actor, $kind . '.' . $event, $id, $scope, $before, $after);
        });
    }

    public function invite(int $actor, int $companyId, ?int $branchId, string $role, string $email, ?int $onboardingId = null): string
    {
        $customId = preg_match('/^custom_([1-9][0-9]*)$/D', $role, $matches) ? (int) $matches[1] : null;
        if ((! isset(AdminAccess::ROLES[$role]) && $customId === null)
            || (($role === 'employee') !== ($onboardingId !== null))
            || ($branchId === null && $role === 'branch_manager')
            || ($branchId !== null && ($role === 'org_admin' || $customId !== null))) {
            throw new DomainException('Select a valid role and scope. Branch managers require one branch.');
        }

        return $this->write(function () use ($actor, $companyId, $branchId, $role, $email, $customId, $onboardingId): string {
            // Lock the company row before checking for duplicates so simultaneous invitations serialize.
            $this->db->table('hr_companies')->where('id', $companyId)->set('id', 'id', false)->update();
            $scope = $this->scope($companyId, $branchId);
            $draft = null;
            if ($onboardingId !== null) {
                $draft = (new EmployeeOnboardingModel($this->db))->lockPending($scope, $onboardingId);
                if ((int) $draft['branch_id'] !== $branchId || $draft['email'] !== $email) {
                    throw new DomainException('Save employee details before sending an invitation.');
                }
                if ($draft['invite_id'] !== null && $this->db->table('hr_invites')->where($scope + [
                    'id' => $draft['invite_id'], 'onboarding_id' => $onboardingId, 'revoked_at' => null, 'expires_at >' => self::now(),
                ])->countAllResults()) {
                    throw new DomainException('An invitation is already pending. Cancel it before issuing a replacement.');
                }
            }
            if ($customId !== null && ! $this->db->table('hr_org_catalog')
                ->where(['id' => $customId, 'kind' => 'role', 'company_id' => $companyId, 'tenant_id' => $scope['tenant_id']])->countAllResults()) {
                throw new DomainException('Select a role from this organization.');
            }
            $pending = $scope + [
                'email' => $email, 'role' => $role, 'accepted_at' => null,
                'revoked_at' => null, 'expires_at >' => self::now(),
            ];
            if ($this->db->table('hr_invites')->where($pending)->countAllResults()) {
                throw new DomainException('An invitation is already pending for this email, role and scope.');
            }
            $token = bin2hex(random_bytes(32));
            $expires = gmdate('Y-m-d\\TH:i:s\\Z', time() + 172800);
            $this->db->table('hr_invites')->insert($scope + [
                'email' => $email, 'role' => $role, 'token_hash' => hash('sha256', $token),
                'created_by' => $actor, 'expires_at' => $expires,
                'onboarding_id' => $onboardingId,
            ]);
            $inviteId = (int) $this->db->insertID();
            if ($draft !== null) {
                $this->db->table('hr_employee_onboarding')->where($scope + [
                    'id' => $onboardingId, 'employee_id' => null, 'invite_id' => $draft['invite_id'], 'email' => $email,
                ])->update(['invite_id' => $inviteId]);
                if ($this->db->affectedRows() !== 1) {
                    throw new DomainException('The employee invitation changed. Refresh and try again.');
                }
            }
            $this->record($actor, 'invite.created', $inviteId, $scope, null, [
                'role' => $role, 'expires_at' => $expires,
            ]);
            return $token;
        });
    }

    public function accept(string $token, ?User $signedIn, string $password): void
    {
        $pending = ['accepted_at' => null, 'revoked_at' => null, 'expires_at >' => self::now()];
        $invite = $this->db->table('hr_invites')->where($pending + ['token_hash' => hash('sha256', $token)])->get()->getRowArray();
        if ($invite === null) {
            throw new DomainException('This invitation is invalid, expired or already used.');
        }

        $this->write(function () use ($invite, $pending, $signedIn, $password): void {
            $companyScope = ['tenant_id' => $invite['tenant_id'], 'company_id' => $invite['company_id']];
            if ($invite['onboarding_id'] !== null) {
                (new \App\Modules\Platform\Services\TenantEntitlements($this->db))->requireSeat((int) $companyScope['tenant_id']);
            }
            // An exit can revoke the invitation while acceptance waits for this company lock.
            (new OrganizationReadModel($this->db))->lock($companyScope);
            $scope = $this->scope((int) $invite['company_id'], $invite['branch_id'] === null ? null : (int) $invite['branch_id']);

            $users = auth()->getProvider();
            $existing = $users->findByCredentials(['email' => $invite['email']]);
            if ($existing !== null || $signedIn !== null) {
                if ($existing === null || $signedIn === null || (int) $existing->id !== (int) $signedIn->id) {
                    throw new DomainException('Sign in with the invited account, then enter the invitation code again.');
                }
                $userId = (int) $signedIn->id;
                $this->requireEmploymentAccess($scope, $userId);
            } else {
                if (strlen($password) < 12 || strlen($password) > 72 || trim($password) === '') {
                    throw new DomainException('Choose a password between 12 and 72 bytes.');
                }
                if (! $users->save(new User(['email' => $invite['email'], 'password' => $password, 'active' => 1]))) {
                    throw new RuntimeException('Unable to create invited account.');
                }
                $userId = (int) $users->getInsertID();
            }

            $now = self::now();
            $pending['expires_at >'] = $now;
            $this->db->table('hr_invites')->where($companyScope + $pending + ['id' => $invite['id']])->update(['accepted_at' => $now]);
            if ($this->db->affectedRows() !== 1) {
                throw new DomainException('This invitation is no longer available.');
            }

            $grantKey = ['user_id' => $userId, 'company_id' => $scope['company_id'],
                'branch_key' => $scope['branch_id'] ?? 0, 'role' => $invite['role']];
            $grant = $this->db->table('hr_access_grants')->where($grantKey)->get()->getRowArray();
            if ($grant === null) {
                $this->db->table('hr_access_grants')->insert($scope + $grantKey + ['granted_at' => self::grantTimestamp()]);
            } elseif ($grant['revoked_at'] !== null) {
                $this->db->table('hr_access_grants')->where('id', $grant['id'])->update(['granted_at' => self::grantTimestamp(), 'revoked_at' => null]);
            }
            if ($invite['onboarding_id'] !== null) {
                $this->completeEmployeeOnboarding($scope, $invite, $userId);
            }
            $this->record($userId, 'invite.accepted', (int) $invite['id'], $scope, null, ['role' => $invite['role']]);
        });
    }

    private function completeEmployeeOnboarding(array $scope, array $invite, int $userId): void
    {
        $condition = $scope + ['id' => $invite['onboarding_id'], 'invite_id' => $invite['id'], 'employee_id' => null];
        $draftId = (int) $invite['onboarding_id'];
        $draft = (new EmployeeOnboardingModel($this->db))->lockPending($scope, $draftId);
        if ((int) $draft['branch_id'] !== (int) $scope['branch_id'] || (int) $draft['invite_id'] !== (int) $invite['id']
            || $draft['email'] !== $invite['email'] || $this->db->table('hr_employees')->where('user_id', $userId)->countAllResults()) {
            throw new DomainException('This invitation cannot be linked to an employee. Contact your Organization Admin.');
        }
        $values = $scope + [
            'user_id' => $userId, 'name' => $draft['name'], 'active' => 1,
            'department_id' => $draft['department_id'], 'designation_id' => $draft['designation_id'],
            'onboarding_profile' => $draft['onboarding_profile'],
            'manager_id' => $draft['manager_id'],
        ];
        if ($draft['manager_id'] !== null && ! $this->db->table('hr_employees')->where([
            'id' => $draft['manager_id'], 'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'], 'active' => 1,
        ])->countAllResults()) {
            throw new DomainException('Ask your Organization Admin to update the reporting manager before accepting the invitation.');
        }
        foreach (EmployeeOnboardingProfile::ASSIGNMENTS as $kind => $label) {
            $column = $kind . '_id';
            $values[$column] = $draft[$column];
            if ($draft[$column] === null) {
                continue;
            }
            $master = $this->db->table('hr_org_catalog')->where([
                'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'],
                'kind' => $kind, 'id' => $draft[$column],
            ])->get()->getRowArray();
            if ($master === null) {
                throw new DomainException('Review the employee’s ' . strtolower($label) . ' assignment.');
            }
            if ($kind === 'shift') {
                AttendanceDates::requireSameDayShift($master['details'] ?? '');
            }
        }
        $this->db->table('hr_employees')->insert($values);
        $employeeId = (int) $this->db->insertID();
        $branch = $this->row('hr_branches', (int) $scope['branch_id']);
        $today = new \DateTimeImmutable('now', new \DateTimeZone($branch['timezone']));
        (new OpeningLeave($this->db))->post($this, $values + ['id' => $employeeId],
            OpeningLeave::decode($draft['opening_leave_snapshot']), $today->format('Y-m-d'));
        (new \App\Modules\Employees\Models\EmployeeHistoryModel($this->db))
            ->assignmentChanges($values + ['id' => $employeeId], null, $userId, $today->format('Y-m-d'));
        $this->db->table('hr_employee_onboarding')->where($condition)->update(['employee_id' => $employeeId]);
        if ($this->db->affectedRows() !== 1) {
            throw new DomainException('This onboarding has already been completed.');
        }
        (new EmployeeOnboardingSalary($this->db))->transfer($this, $userId, $scope, $draftId, $employeeId);
        (new EmployeeNumberModel($this->db))->transfer($scope, $draftId, $employeeId);
        (new EmployeeNumber($this->db))->save($this, $userId, $scope, $employeeId, false, '');
        (new \App\Modules\Employees\Models\EmployeeSensitiveRecordModel($this->db))->transfer($scope, $draftId, $employeeId);
        (new \App\Modules\Employees\Models\EmployeeWorkBranchModel($this->db))->transfer($scope, $draftId, $employeeId);
        $documents = (new EmployeeDocumentModel($this->db))->transferFromOnboarding($scope, $draftId, $employeeId);
        $schedules = (new EmployeeScheduleModel($this->db))->transferFromOnboarding($scope, $draftId, $employeeId);
        if ($documents > 0 || $schedules > 0) {
            $this->record($userId, 'employee_onboarding.setup_transferred', $draftId, $scope, null, [
                'employee_id' => $employeeId, 'documents' => $documents, 'schedules' => $schedules,
            ]);
        }
        unset($values['onboarding_profile']);
        $this->record($userId, 'employee.created', $employeeId, $scope, null, $values);
    }

    public function revoke(int $actor, string $table, int $id, array $scope = [], ?string $reason = null, ?string $revokedAt = null): bool
    {
        return $this->write(function () use ($actor, $table, $id, $scope, $reason, $revokedAt): bool {
            $key = ['id' => $id] + $scope;
            $row = $this->db->table($table)->where($key)->get()->getRowArray()
                ?? throw new DomainException('Select an access record in scope.');
            $now = $revokedAt ?? self::now();
            if ($table === 'hr_invites') {
                $this->db->table($table)->where($key + ['revoked_at' => null, 'accepted_at' => null])->update(['revoked_at' => $now]);
                $revoked = $this->db->affectedRows() === 1;
            } else {
                $revoked = (new OrganizationGrantModel($this->db))->revokeActive($key, $now);
            }
            if (! $revoked) {
                return false;
            }
            $after = ['revoked_at' => $now];
            if ($reason !== null) {
                $after += ['reason' => $reason, 'role' => $row['role']];
            }
            $this->record($actor, $table === 'hr_invites' ? 'invite.revoked' : 'grant.revoked', $id, $row, ['revoked_at' => null], $after);
            return true;
        });
    }

    public function restoreGrant(int $actor, array $scope, int $id, ?string $reason = null): void
    {
        $this->write(function () use ($actor, $scope, $id, $reason): void {
            (new OrganizationReadModel($this->db))->lock($scope);
            $key = $scope + ['id' => $id];
            $grant = $this->db->table('hr_access_grants')->where($key)->get()->getRowArray();
            if ($grant === null || $grant['role'] === 'org_admin') {
                throw new DomainException('Select an access grant managed by this organization.');
            }
            $this->requireEmploymentAccess($scope, (int) $grant['user_id']);

            $branch = $grant['branch_id'] === null ? null : (int) $grant['branch_id'];
            $auditScope = $this->scope((int) $grant['company_id'], $branch);
            $changes = ['granted_at' => self::grantTimestamp(), 'revoked_at' => null];
            $this->db->table('hr_access_grants')->where($key)->where('revoked_at !=', null)->update($changes);
            if ($this->db->affectedRows() === 1) {
                if ($reason !== null) {
                    $changes += ['reason' => $reason, 'role' => $grant['role']];
                }
                $this->record($actor, 'grant.restored', $id, $auditScope, ['revoked_at' => $grant['revoked_at']], $changes);
            }
        });
    }

    private function requireEmploymentAccess(array $scope, int $account): void
    {
        $employee = (new EmployeeModel($this->db))->idForAccount($scope, $account);
        if ($employee !== null && (new EmployeeHistoryModel($this->db))->hasExited($scope + ['id' => $employee])) {
            throw new DomainException('Record the employee’s rehire before granting organization access again.');
        }
    }
}
