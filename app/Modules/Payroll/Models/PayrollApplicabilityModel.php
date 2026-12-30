<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Models;

use CodeIgniter\Model;

final class PayrollApplicabilityModel extends Model
{
    protected $table = 'hr_payroll_applicability';

    public function ready(): bool
    {
        return $this->db->tableExists($this->table);
    }

    // Zero IDs identify the organization template, never an employee decision.
    public function latest(array $scope, int $employee = 0, int $profile = 0): ?array
    {
        return $this->ready() ? $this->scoped($scope)->where(['employee_id' => $employee, 'profile_id' => $profile])
            ->orderBy('revision', 'DESC')->get(1)->getRowArray() : null;
    }

    public function defaultsForMonth(array $scope, string $month): ?array
    {
        return $this->ready() ? $this->scoped($scope)->where(['employee_id' => 0, 'profile_id' => 0])
            ->where('effective_month <=', $month)->orderBy('revision', 'DESC')->get(1)->getRowArray() : null;
    }

    public function append(array $scope, array $values): int
    {
        $this->db->table($this->table)->insert([
            'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'],
        ] + $values);
        return (int) $this->db->insertID();
    }

    /** Load only the already authorized profiles, in batches for large payrolls. */
    public function effective(array $scope, array $profileIds, string $month): array
    {
        if (! $profileIds || ! $this->ready()) {
            return [];
        }
        $result = [];
        foreach (array_chunk($profileIds, 500) as $ids) {
            $rows = $this->scoped($scope)->select('employee_id, profile_id, effective_month, applicability, revision')
                ->whereIn('profile_id', $ids)->where('effective_month <=', $month)
                ->orderBy('effective_month', 'DESC')->orderBy('revision', 'DESC')->get()->getResultArray();
            foreach ($rows as $row) {
                $result[$row['employee_id']][$row['profile_id']] ??= $row;
            }
        }
        return $result;
    }

    private function scoped(array $scope): \CodeIgniter\Database\BaseBuilder
    {
        return $this->db->table($this->table)->where([
            'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'],
        ]);
    }
}
