<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class PayrollFinalEmployeeModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_final_employees';

    public function addRoster(array $scope, int $run, array $ids): void
    {
        $links = array_map(static fn (int $employee): array => $scope + ['run_id' => $run, 'employee_id' => $employee], $ids);
        $this->db->table($this->table)->insertBatch($links);
    }

    public function contains(array $scope, int $run, int $employee): bool
    {
        return $this->inOrganization($scope)->where(['run_id' => $run, 'employee_id' => $employee])->countAllResults() > 0;
    }

    public function published(array $employee): array
    {
        return $this->lockedForEmployee($employee)->select('r.id, r.month_start')
            ->where('r.published_at IS NOT NULL')->orderBy('r.month_start', 'DESC')->get()->getResultArray();
    }

    public function publishedSince(array $employee, string $since): int
    {
        return $this->lockedForEmployee($employee)->where('r.published_at >=', $since)->countAllResults();
    }

    public function lastLockedMonth(array $employee): ?string
    {
        if (! $this->db->tableExists($this->table)) {
            return null;
        }
        return $this->lockedForEmployee($employee)->select('r.month_start')->orderBy('r.month_start', 'DESC')->get(1)->getRowArray()['month_start'] ?? null;
    }

    public function unsettled(array $employee): array
    {
        return $this->lockedForEmployee($employee)->select('r.id, r.month_start')
            ->where('r.settled_at', null)->orderBy('r.month_start', 'DESC')->get(100)->getResultArray();
    }

    private function lockedForEmployee(array $employee): BaseBuilder
    {
        $table = $this->table;
        return $this->inOrganization($employee)
            ->join('hr_payroll_final_runs r', "r.id = $table.run_id AND r.tenant_id = $table.tenant_id AND r.company_id = $table.company_id")
            ->where(["$table.employee_id" => $employee['id'], 'r.state' => 'locked']);
    }
}
