<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\EmployeePayrollProfileModel;
use App\Modules\Payroll\Models\EmployeePayslipModel;
use App\Modules\Payroll\Models\PayrollApplicabilityModel;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Payroll\Models\PayrollStatutoryPolicyModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeZone;
use DomainException;

final class PayrollApplicability
{
    private PayrollApplicabilityModel $records;

    public function __construct(private BaseConnection $db)
    {
        $this->records = new PayrollApplicabilityModel($db);
    }

    public static function values(?array $record): array
    {
        return json_decode($record['applicability'] ?? '{}', true, flags: JSON_THROW_ON_ERROR)
            + array_fill_keys(array_keys(EmployeePayrollProfiles::APPLICABILITY), '');
    }

    public function ptPolicy(array $employee, string $month): ?array
    {
        $policies = new PayrollStatutoryPolicyModel($this->db);
        $branch = (int) $employee['branch_id'];
        return $policies->ready() ? ($policies->effective($employee, $month, [$branch])["pt:$branch"] ?? null) : null;
    }

    public function withDeductions(array $input, array $before, array $flags, ?array $employee, string $month): array
    {
        $rules = SalaryDeductions::parse($input, $before, $flags, $employee);
        $amount = $input['pt_amount'] ?? '';
        if (! is_string($amount)) {
            throw new DomainException('Enter a valid monthly PT amount.');
        }
        $sameBranch = ! $employee || ($before['pt_branch'] ?? null) === (int) $employee['branch_id'];
        if (! array_key_exists('pt_amount', $input) && $sameBranch && (! $employee || $flags['pt'] === 'yes')) {
            $flags += array_intersect_key($before, array_flip(['pt_minor', 'pt_branch']));
        } else {
            unset($rules['pt']);
            if (trim($amount) !== '') {
                if ($employee && $flags['pt'] !== 'yes') {
                    throw new DomainException('Select Applies before setting employee PT.');
                }
                if ($employee) {
                    $policy = $this->ptPolicy($employee, $month);
                    if (! empty($policy['formula']['automatic']) || ($policy['coverage'] ?? '') === 'not_applicable') {
                        throw new DomainException('The branch policy controls PT for this month. Clear the manual amount before saving.');
                    }
                    $flags['pt_branch'] = (int) $employee['branch_id'];
                }
                $pt = SalaryDeductions::rule($input['pt_basis'] ?? 'fixed', $amount, 'PT');
                if ($pt['basis'] === 'fixed') {
                    $flags['pt_minor'] = $pt['value'];
                } else {
                    $rules['pt'] = $pt;
                }
            }
        }
        if ($rules) {
            $flags['deductions'] = $rules;
        }
        return $flags;
    }

    public function save(array $scope, int $actor, array $input, ?array $employee = null): void
    {
        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter a reason of up to 200 characters.');
        }
        $flags = [];
        foreach (EmployeePayrollProfiles::APPLICABILITY as $key => $label) {
            if (! in_array($input[$key] ?? null, ['', 'yes', 'no'], true)) {
                throw new DomainException("Choose a valid setting for $label.");
            }
            $flags[$key] = $input[$key];
        }

        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $actor, $employee, $flags, $input, $reason): void {
            $organizations = new OrganizationReadModel($this->db);
            $organizations->lock($scope);
            $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
            if (! $company || ! PayrollStatutoryPolicies::supports($company) || ! $this->records->ready()) {
                throw new DomainException('India payroll and the statutory settings migration are required.');
            }
            $access = AdminAccess::organizationAccess($actor, $company);
            $required = ['employees', 'payroll_inputs'];
            $permissions = $access['company'];
            $profile = null;
            $month = null;
            $id = 0;
            if ($employee === null) {
                $required[] = PayrollStatutoryPolicies::MANAGE;
            } else {
                $id = (int) $employee['id'];
                $employee = (new EmployeeModel($this->db))->lockAtExpectedBranch(
                    $scope + ['branch_id' => $employee['branch_id']], $id, true,
                );
                $permissions = AdminAccess::permissionsForBranch($access, (int) $employee['branch_id']);
                if ($message = EmployeePayrollProfiles::readOnlyReason($employee)) {
                    throw new DomainException($message);
                }
            }
            if (array_diff($required, $permissions)) {
                throw new DomainException('You do not have permission to change these settings.');
            }

            if ($employee !== null) {
                $month = PayrollPreparation::month($input['effective_month'] ?? null, new DateTimeZone($company['timezone']))?->format('Y-m-d');
                if (! $month) {
                    throw new DomainException('Choose a valid effective month.');
                }
                $salary = (new EmployeeSalaryModel($this->db))->effectiveForEmployee($employee + ['employee_id' => $id], $month, 'INR');
                $profile = $salary ? (new EmployeePayrollProfileModel($this->db))->forSalary($employee, (int) $salary['id']) : null;
                if (! $profile || (string) $profile['id'] !== ($input['profile_id'] ?? null)) {
                    throw new DomainException('Open the salary structure that applies to the selected month.');
                }
                $locked = (new PayrollFinalEmployeeModel($this->db))->lastLockedMonth($employee);
                $filed = (new EmployeePayslipModel($this->db))->lastFiledMonth($employee);
                if ($month <= max($locked ?? '', $filed ?? '')) {
                    throw new DomainException('Choose a month after the latest locked payroll or filed payslip.');
                }
            }

            $profileId = (int) ($profile['id'] ?? 0);
            $last = $this->records->latest($scope, $id, $profileId);
            if ($employee === null) {
                $zone = new DateTimeZone($company['timezone']);
                $month = isset($input['effective_month'])
                    ? PayrollPreparation::month($input['effective_month'], $zone)?->format('Y-m-d')
                    : ($last['effective_month'] ?? (new \DateTimeImmutable('now', $zone))->format('Y-m-01'));
                if (! $month) {
                    throw new DomainException('Choose a valid month for the PT default.');
                }
            }
            $revision = (int) ($last['revision'] ?? 0);
            if (($input['revision'] ?? null) !== (string) $revision || ($last['effective_month'] ?? '') > ($month ?? '')) {
                throw new DomainException('Refresh the page and use the latest settings and effective month.');
            }
            $before = self::values($last ?? $profile);
            $flags = $this->withDeductions($input, $before, $flags, $employee, $month);
            if ($before == $flags) {
                throw new DomainException('These settings are already saved.');
            }
            $row = $this->records->append($scope, [
                'employee_id' => $id, 'profile_id' => $profileId, 'revision' => $revision + 1,
                'effective_month' => $month, 'applicability' => json_encode($flags, JSON_THROW_ON_ERROR),
                'actor_id' => $actor, 'reason' => $reason, 'created_at' => Administration::now(),
            ]);
            $admin->record($actor, $id ? 'payroll.applicability_changed' : 'payroll.defaults_changed',
                $id ?: (int) $scope['company_id'], $employee ?? $scope, self::auditFields($before),
                self::auditFields($flags) + [
                    'record_id' => $row, 'profile_id' => $profileId, 'effective_month' => $month, 'reason' => $reason,
                    'pt_amount_changed' => ($before['pt_minor'] ?? $before['deductions']['pt'] ?? null)
                        !== ($flags['pt_minor'] ?? $flags['deductions']['pt'] ?? null),
                    'deductions_changed' => ($before['deductions'] ?? []) !== ($flags['deductions'] ?? []),
                ]);
        });
    }

    private static function auditFields(array $settings): array
    {
        return array_diff_key($settings, ['pt_minor' => true, 'deductions' => true])
            + ['deduction_methods' => array_map(static fn ($rule) => $rule['basis'], $settings['deductions'] ?? [])];
    }
}
