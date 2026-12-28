<?php

namespace App\Modules\Employees\Services;

use DomainException;

final class ReportingLine
{
    private array $employees;

    public function __construct(array $employees)
    {
        $this->employees = array_column($employees, null, 'id');
    }

    public function managerOptions(?int $employeeId): array
    {
        $options = [];
        foreach ($this->employees as $id => $employee) {
            if ($employee['active'] && $this->problem($employeeId, (int) $id) === null) {
                $options[$id] = $employee['name'];
            }
        }
        return $options;
    }

    public function validateManager(?int $employeeId, int $managerId): void
    {
        if (empty($this->employees[$managerId]['active'])) {
            throw new DomainException('Choose an active reporting manager from this organization.');
        }
        $problem = $this->problem($employeeId, $managerId);
        if ($problem !== null) {
            throw new DomainException($problem);
        }
    }

    private function problem(?int $employeeId, int $managerId): ?string
    {
        if ($employeeId === $managerId) {
            return 'An employee cannot be their own reporting manager.';
        }
        $visited = [];
        $id = $managerId;
        while ($id !== null) {
            if ($id === $employeeId) {
                return 'Choose another manager. The selected person already reports to this employee, directly or indirectly.';
            }
            if (isset($visited[$id])) {
                return 'Choose another manager. The selected manager’s reporting line already contains a loop.';
            }
            $manager = $this->employees[$id] ?? null;
            if ($manager === null) {
                return 'Choose another manager. The selected manager’s reporting line is incomplete.';
            }
            $visited[$id] = true;
            $id = isset($manager['manager_id']) ? (int) $manager['manager_id'] : null;
        }
        return null;
    }
}
