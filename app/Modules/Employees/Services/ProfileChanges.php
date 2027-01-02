<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\ProfileRequestModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class ProfileChanges
{
    public const FIELDS = [
        'phone' => 'Phone', 'address_1' => 'Address line 1', 'address_2' => 'Address line 2',
        'city' => 'City', 'region' => 'State or region', 'country' => 'Country', 'postcode' => 'Postcode',
    ] + EmployeeOnboardingProfile::EMERGENCY_FIELDS;

    public function __construct(private BaseConnection $db)
    {
    }

    public function request(int $actor, array $input): void
    {
        $employees = new EmployeeModel($this->db);
        $employee = $employees->activeForAccount($actor) ?? throw new DomainException('Employee access is required.');
        $admin = new Administration($this->db);
        $admin->write(function () use ($actor, $input, $employees, $employee, $admin): void {
            $employees->lockForChange($employee, (int) $employee['id']);
            $employee = $employees->activeForAccount($actor) ?? throw new DomainException('Employee access is required.');
            $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
            $changes = $previous = [];
            foreach (self::FIELDS as $field => $label) {
                if (! array_key_exists($field, $input)) {
                    continue;
                }
                $value = $input[$field];
                if (! is_string($value) || mb_strlen(trim($value)) > EmployeeOnboardingProfile::FIELD_LIMITS[$field]) {
                    throw new DomainException('Check the value for ' . $label . '.');
                }
                $value = trim($value);
                if ($value !== ($profile[$field] ?? '')) {
                    $changes[$field] = $value;
                    $previous[$field] = $profile[$field] ?? '';
                }
            }
            if ($changes === []) {
                throw new DomainException('Enter at least one change.');
            }
            $model = new ProfileRequestModel($this->db);
            foreach ($model->forEmployee($employee) as $request) {
                if ($request['status'] === 'pending') {
                    throw new DomainException('You already have a pending profile change request.');
                }
            }
            $id = $model->insert([
                'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
                'employee_id' => $employee['id'], 'actor_id' => $actor, 'created_at' => Administration::now(),
                'status' => 'pending', 'changes' => json_encode($changes, JSON_THROW_ON_ERROR),
                'previous_values' => json_encode($previous, JSON_THROW_ON_ERROR),
            ]);
            $admin->record($actor, 'profile.requested', (int) $id, $employee, null, ['fields' => array_keys($changes)]);
        });
    }

    public function decide(array $scope, int $employeeId, int $requestId, int $actor, string $decision, string $reason = ''): void
    {
        $reason = trim($reason);
        if (($decision === 'rejected' && $reason === '') || mb_strlen($reason) > 200) {
            throw new DomainException('Enter a rejection reason of up to 200 characters.');
        }
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new DomainException('Choose approve or reject.');
        }
        $employees = new EmployeeModel($this->db);
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $employeeId, $requestId, $actor, $decision, $employees, $admin, $reason): void {
            (new OrganizationReadModel($this->db))->lock($scope);
            $employees->lockForChange($scope, $employeeId);
            $employee = $employees->requireInOrganization($scope, $employeeId);
            if ((int) $employee['user_id'] === $actor) {
                throw new DomainException('You cannot review your own profile request.');
            }
            $model = new ProfileRequestModel($this->db);
            $request = array_column($model->forEmployee($employee), null, 'id')[$requestId] ?? null;
            if ($request === null || $request['status'] !== 'pending') {
                throw new DomainException('Select a pending request for this employee.');
            }
            if ($decision === 'approved') {
                $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
                foreach (json_decode($request['previous_values'], true, flags: JSON_THROW_ON_ERROR) as $field => $value) {
                    if (($profile[$field] ?? '') !== $value) {
                        throw new DomainException('The profile changed since submission. Reject the request and ask the employee to resubmit.');
                    }
                }
                $changes = json_decode($request['changes'], true, flags: JSON_THROW_ON_ERROR);
                if (isset($changes['phone'])) {
                    (new EmployeeContacts($this->db, $scope, $employeeId))->reserve('', $changes['phone']);
                }
                $employees->updateInOrganization($scope, $employeeId, [
                    'onboarding_profile' => json_encode(array_replace($profile, $changes), JSON_THROW_ON_ERROR),
                ]);
            }
            if (! $model->review($employee, $requestId, [
                'status' => $decision, 'reviewer_id' => $actor, 'reviewed_at' => Administration::now(),
            ])) {
                throw new DomainException('This request was already reviewed.');
            }
            $admin->record($actor, 'profile.' . $decision, $requestId, $employee, ['status' => 'pending'], ['status' => $decision, 'reason' => $reason]);
        });
    }
}
