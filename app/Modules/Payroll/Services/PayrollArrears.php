<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollArrearsModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Models\PayrollInputEventModel;
use App\Modules\Payroll\Models\PayrollInputModel;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class PayrollArrears
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function create(array $scope, int $runId, int $employeeId, int $actor, array $form): int
    {
        $reference = WorkInput::text($form['approved_reference'] ?? null, 3, 80, 'Enter the approval reference for the corrected salary.');
        $reason = WorkInput::text($form['input_reason'] ?? null, 3, 250, 'Enter a calculation reason.');
        $month = WorkInput::text($form['month'] ?? null, 7, 7, 'Choose a later payroll month.');
        $admin = new Administration($this->db);
        return $admin->write(function () use ($scope, $runId, $employeeId, $actor, $form, $reference, $reason, $month): int {
            (new OrganizationReadModel($this->db))->lock($scope);
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, $employeeId);
            $employee = $employees->requireInOrganization($scope, $employeeId);
            $run = (new PayrollFinalRunModel($this->db))->record($scope, $runId);
            if ($run === null || $run['state'] !== 'locked' || (int) $employee['user_id'] === $actor) {
                throw new DomainException('Select another employee from a locked source payroll run.');
            }
            $snapshot = (new PayrollRunSnapshot($this->db))->read($run);
            $person = $snapshot['people'][$employeeId] ?? throw new DomainException('Select an employee included in the locked run.');
            $workpaper = $this->compute($snapshot, $person, $form);
            $payload = json_encode($workpaper, JSON_THROW_ON_ERROR);
            $key = $form['request_key'] ?? '';
            if (! is_string($key) || preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1) {
                throw new DomainException('Reload the arrears form before continuing.');
            }
            $model = new PayrollArrearsModel($this->db);
            $existing = $model->source($scope, $runId, $employeeId);
            if ($existing !== null) {
                $original = (new PayrollInputEventModel($this->db))->version($scope, (int) $existing['input_id'], 1);
                $input = (new PayrollInputModel($this->db))->record($scope, (int) $existing['input_id']);
                if ((int) $existing['actor_id'] === $actor && $existing['approved_reference'] === $reference && $existing['payload'] === $payload
                    && ($input['request_key'] ?? null) === $key && ($original['month_start'] ?? null) === "$month-01"
                    && ($original['input_reason'] ?? null) === $reason) {
                    return (int) $existing['input_id'];
                }
                throw new DomainException('This employee and locked run already have an arrears workpaper. Review the existing input.');
            }
            $amount = $workpaper['difference'];
            $id = (new PayrollInputs($this->db))->create($scope, $actor, [
                'employee_id' => $employeeId, 'adjusted_run_id' => $runId, 'month' => $month, 'category' => 'arrears',
                'amount' => EmployeePayrollProfilePresenter::decimal($amount), 'input_reason' => $reason,
                'reference' => "HRM-ARREARS-$runId-$employeeId", 'request_key' => $key,
            ], source: 'arrears');
            $model->append($scope + [
                'input_id' => $id, 'run_id' => $runId, 'employee_id' => $employeeId, 'payload' => $payload,
                'approved_reference' => $reference, 'currency' => $snapshot['currency'], 'amount_minor' => $amount,
                'actor_id' => $actor, 'recorded_at' => Administration::now(),
            ]);
            return $id;
        });
    }

    public function compute(array $run, array $person, array $amounts): array
    {
        $currency = $run['currency'];
        $units = (int) $person['payableUnits'];
        $denominator = (int) $run['denominator'];
        if ($currency !== 'INR' || $units <= 0 || $units > $denominator || $denominator > 62) {
            throw new DomainException('This calculation requires a locked INR payroll row with payable days.');
        }
        $fixed = array_column(array_filter($person['lines'], static fn (array $line): bool => $line['kind'] === 'fixed'), null, 'label');
        $items = [];
        $difference = 0;
        foreach (EmployeePayrollProfiles::COMPONENTS as $key => $label) {
            $input = $amounts[$key] ?? null;
            if (! isset($fixed[$label]) || ! is_string($input) || preg_match('/\A(\d{1,8})(?:\.(\d{1,2}))?\z/', $input, $parts) !== 1) {
                throw new DomainException('Enter each corrected monthly fixed component with up to two decimal places.');
            }
            $minor = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
            $earned = intdiv($minor * $units + intdiv($denominator, 2), $denominator);
            $paid = (int) $fixed[$label]['amount'];
            $items[] = ['label' => $label, 'oldBase' => (int) $fixed[$label]['base'], 'newBase' => $minor, 'paid' => $paid, 'recalculated' => $earned];
            $difference += $earned - $paid;
        }
        if ($difference <= 0 || $difference > 9_999_999_999) {
            throw new DomainException('The corrected amounts must produce a positive arrears amount within payroll input limits.');
        }
        return compact('units', 'denominator', 'currency', 'items', 'difference');
    }
}
