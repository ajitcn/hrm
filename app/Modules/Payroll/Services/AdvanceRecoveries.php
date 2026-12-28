<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\EmployeeAdvanceModel;
use App\Modules\Payroll\Models\PayrollInputModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class AdvanceRecoveries
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function option(array $employee, int $advanceId, string $currency): ?array
    {
        $advance = (new EmployeeAdvanceModel($this->db))->forInput($employee, $advanceId);
        if ($advance === null || $advance['voided_at'] !== null || $advance['currency'] !== $currency) {
            return null;
        }
        $approved = (new PayrollInputModel($this->db))->approvedRecoveryTotals($employee, $advanceId)[$advanceId] ?? 0;
        return $advance + ['available_minor' => (int) $advance['amount_minor'] - $approved];
    }

    /** Called with the employee locked by the payroll input writer. */
    public function validate(array $employee, array $input): void
    {
        if ($input['category'] !== 'advance_recovery') {
            return;
        }
        $advance = $input['advance_id'] === null
            ? null : $this->option($employee, (int) $input['advance_id'], $input['currency']);
        if ($advance === null) {
            throw new DomainException('Choose an active payment record for this employee in the payroll currency.');
        }
        if (substr($advance['paid_on'], 0, 7) > substr($input['month_start'], 0, 7)) {
            throw new DomainException('Choose the month of payment or a later month for recovery.');
        }
        if ((int) $input['amount_minor'] > $advance['available_minor']) {
            throw new DomainException('The recovery amount exceeds the advance balance available for approval.');
        }
    }
}
