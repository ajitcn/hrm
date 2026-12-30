<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use App\Modules\Payroll\Services\PayrollGrossCalculator;

final class PayrollProgressModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_calculation_drafts';

    // A reopened attendance sheet invalidates the old calculation as a continuation target.
    public function calculation(array $scope, int $draft, int $lock): ?int
    {
        if (! $this->db->tableExists($this->table)) {
            return null;
        }
        $row = $this->inOrganization($scope)->select('id')
            ->where(['draft_id' => $draft, 'attendance_event_id' => $lock])
            ->whereIn('formula_version', [PayrollGrossCalculator::VERSION, PayrollGrossCalculator::SCHEDULED_DEDUCTION_VERSION])
            ->orderBy('id', 'DESC')->get(1)->getRowArray();

        return $row === null ? null : (int) $row['id'];
    }
}
