<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class LoanCorrectionModel extends OrganizationScopedModel
{
    protected $table = 'hr_salary_loan_corrections';

    public function history(array $scope, int $loan): array
    {
        return $this->forLoan($scope, $loan)->orderBy('version', 'DESC')->get()->getResultArray();
    }

    public function active(array $scope, int $loan): ?array
    {
        return $this->forLoan($scope, $loan)->where('open_slot', 1)->get()->getRowArray();
    }

    public function successorOf(array $scope, int $loan): ?array
    {
        return $this->inOrganization($scope)->where('successor_loan_id', $loan)->get()->getRowArray();
    }

    public function forRequest(array $scope, int $loan, string $key): ?array
    {
        return $this->forLoan($scope, $loan)->where('request_key', $key)->get()->getRowArray();
    }

    public function referenceExists(array $scope, string $reference): bool
    {
        return $this->inOrganization($scope)->where('reference', $reference)->countAllResults() > 0;
    }

    public function add(array $record): int
    {
        $this->db->table($this->table)->insert($record);
        return (int) $this->db->insertID();
    }

    public function decide(array $scope, int $loan, int $id, array $changes): bool
    {
        $this->forLoan($scope, $loan)->where(['id' => $id, 'state' => 'pending'])->update($changes);
        return $this->db->affectedRows() === 1;
    }

    private function forLoan(array $scope, int $loan): BaseBuilder
    {
        return $this->inOrganization($scope)->where('loan_id', $loan);
    }
}
