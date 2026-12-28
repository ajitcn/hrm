<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class ExitSettlementModel extends OrganizationScopedModel
{
    protected $table = 'hr_exit_settlements';

    public function history(array $employee, int $case): array
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'offboarding_id' => $case])
            ->orderBy('version', 'DESC')->get()->getResultArray();
    }

    public function add(array $record): int
    {
        $this->db->table($this->table)->insert($record);
        return (int) $this->db->insertID();
    }

    public function transition(array $record, array $changes): bool
    {
        $this->inOrganization($record)->where(['id' => $record['id'], 'state' => $record['state']])->update($changes);
        return $this->db->affectedRows() === 1;
    }

    public function referenceUsed(array $scope, string $reference): bool
    {
        return $this->inOrganization($scope)->where('payment_reference', $reference)->countAllResults() > 0;
    }
}
