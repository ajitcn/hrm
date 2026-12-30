<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\EmployeePayrollProfileModel;
use App\Modules\Payroll\Models\PayrollApplicabilityModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class StartingPayroll
{
    public function __construct(private BaseConnection $db)
    {
    }

    public static function requested(array $input): bool
    {
        foreach (['basic', 'housing', 'other', 'annual_ctc', 'pf', 'esi', 'pt', 'pt_amount'] as $key) {
            if (($input[$key] ?? '') !== '') {
                return true;
            }
        }
        foreach ((array) ($input['deductions'] ?? []) as $item) {
            if (($item['value'] ?? '') !== '') {
                return true;
            }
        }
        return false;
    }

    public function prepare(array $scope, array $salary, array $input): array
    {
        if (($input['basic'] ?? '') === '') {
            throw new DomainException('Enter basic pay and the salary split to save deductions and coverage.');
        }
        $parts = [];
        foreach (EmployeePayrollProfiles::COMPONENTS as $key => $label) {
            $value = $input[$key] ?? '';
            $parts[$key] = $value === '' ? '0' : $value;
        }
        $components = EmployeePayrollProfiles::fixedComponents($parts, $salary['monthly_minor']);
        $month = $salary['effective_month'];
        $defaults = PayrollApplicability::values((new PayrollApplicabilityModel($this->db))->defaultsForMonth($scope, $month));
        $flags = [];
        foreach (EmployeePayrollProfiles::APPLICABILITY as $key => $label) {
            $value = $input[$key] ?? '';
            if (! in_array($value, ['', 'yes', 'no'], true)) {
                throw new DomainException("Check the coverage for $label.");
            }
            $flags[$key] = $value === '' ? $defaults[$key] : $value;
            if ($flags[$key] !== 'yes' && (($input['deductions'][$key]['value'] ?? '') !== ''
                || ($input['deductions'][$key . '_employer']['value'] ?? '') !== '')) {
                throw new DomainException("Select Applies for $label or clear the override for this salary month.");
            }
        }
        $settings = (new PayrollApplicability($this->db))->withDeductions($input, [], $flags, $scope, $month);
        $ctc = $input['annual_ctc'] ?? '';
        $salary['starting_profile'] = json_encode([
            'components' => $components,
            'annual_ctc_minor' => $ctc === '' ? null : EmployeePayrollProfiles::minor($ctc),
            'applicability' => $settings,
        ], JSON_THROW_ON_ERROR);
        return $salary;
    }

    public static function validateTotal(array $salary): array
    {
        $profile = json_decode($salary['starting_profile'], true, flags: JSON_THROW_ON_ERROR);
        if (array_sum($profile['components']) !== (int) $salary['monthly_minor']) {
            throw new DomainException('Update the salary split so it matches the new monthly salary.');
        }
        return $profile;
    }

    /** Both direct creation and invitation acceptance already own the employee transaction. */
    public function attach(Administration $admin, int $actor, array $scope, int $salaryId, array $salary, string $json): void
    {
        $profile = self::validateTotal($salary + ['starting_profile' => $json]);
        $id = (new EmployeePayrollProfileModel($this->db))->add(['id' => $scope['employee_id']] + $scope, [
            'salary_id' => $salaryId, 'effective_month' => $salary['effective_month'],
            'components' => json_encode($profile['components'], JSON_THROW_ON_ERROR),
            'annual_ctc_minor' => $profile['annual_ctc_minor'],
            'applicability' => json_encode($profile['applicability'], JSON_THROW_ON_ERROR),
            'created_at' => Administration::now(),
        ]);
        $admin->record($actor, 'employee_payroll_profile.recorded', $id, $scope, null, [
            'employee_id' => $scope['employee_id'], 'effective_month' => $salary['effective_month'],
            'reason' => 'Starting salary from onboarding',
        ]);
    }
}
