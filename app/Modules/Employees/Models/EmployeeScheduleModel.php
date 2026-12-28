<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\ConnectionInterface;
use CodeIgniter\Validation\ValidationInterface;

final class EmployeeScheduleModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_schedules';
    protected $useAutoIncrement = false;
    protected $allowedFields = ['tenant_id', 'company_id', 'employee_id', 'effective_date', 'timezone', 'assignments'];
    private string $owner = 'employee_id';

    public function __construct(?ConnectionInterface $db = null, ?ValidationInterface $validation = null, bool $onboarding = false)
    {
        if ($onboarding) {
            $this->table = 'hr_onboarding_schedules';
            $this->owner = 'onboarding_id';
            $this->allowedFields = array_diff($this->allowedFields, ['employee_id']);
            $this->allowedFields[] = 'onboarding_id';
        }
        parent::__construct($db, $validation);
    }

    public function versionsForOrganization(array $scope, ?string $throughDate = null, ?array $employeeIds = null): array
    {
        $query = $this->inOrganization($scope);
        if ($throughDate !== null) {
            $query->where('effective_date <=', $throughDate);
        }
        if ($employeeIds !== null) {
            $query->whereIn($this->owner, $employeeIds ?: [0]);
        }
        return $query->orderBy('effective_date', 'DESC')->get()->getResultArray();
    }

    public function historyForEmployee(array $scope): array
    {
        return $this->inOrganization($scope)->where($this->owner, $scope[$this->owner])
            ->orderBy('effective_date', 'DESC')->get()->getResultArray();
    }

    public function hasPatternBefore(array $scope, string $throughDate, string $pattern, ?int $employee = null): bool
    {
        $query = $this->inOrganization($scope)->select($this->owner)
            ->where('effective_date <=', $throughDate)->like('assignments', $pattern);
        if ($employee !== null) {
            $query->where($this->owner, $employee);
        }
        return $query->get(1)->getRowArray() !== null;
    }

    public function latestForEmployee(array $scope, ?string $throughDate = null): ?array
    {
        $query = $this->inOrganization($scope)->where($this->owner, $scope[$this->owner]);
        if ($throughDate !== null) {
            $query->where('effective_date <=', $throughDate);
        }
        return $query->orderBy('effective_date', 'DESC')->get(1)->getRowArray();
    }

    public function append(array $values): void
    {
        // The database enforces a composite key, which CI4 Model::insert does not support.
        $this->inOrganization($values)->insert(array_intersect_key($values, array_flip($this->allowedFields)));
    }

    public function transferFromOnboarding(array $scope, int $draftId, int $employeeId): int
    {
        $staging = new self($this->db, onboarding: true);
        $query = $staging->inOrganization($scope)->where('onboarding_id', $draftId);
        $versions = ($this->db->DBDriver === 'MySQLi'
            ? $this->db->query($query->getCompiledSelect() . ' FOR UPDATE')
            : $query->get())->getResultArray();
        foreach ($versions as $version) {
            $this->append($version + ['employee_id' => $employeeId]);
        }
        $staging->inOrganization($scope)->where('onboarding_id', $draftId)->delete();
        return count($versions);
    }
}
