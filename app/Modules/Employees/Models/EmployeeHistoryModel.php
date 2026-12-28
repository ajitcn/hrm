<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;
use App\Modules\Organizations\Services\Administration;

final class EmployeeHistoryModel extends OrganizationScopedModel
{
    public const ASSIGNMENTS = ['branch_id', 'department_id', 'designation_id', 'manager_id', 'shift_id', 'weekly_off_id', 'attendance_id', 'leave_id'];
    public const PROBATION_REVIEWS = ['probation_confirmed', 'probation_extended'];
    protected $table = 'hr_employee_history';
    protected $allowedFields = ['tenant_id', 'company_id', 'employee_id', 'actor_id', 'created_at', 'kind', 'details', 'effective_date'];

    public function contractChanges(array $scope, array $ids, string $from): array
    {
        return $this->inOrganization($scope)->select('employee_id, kind, effective_date, details')
            ->whereIn('employee_id', $ids ?: [0])
            ->where(['kind' => 'contracted_hours_changed', 'effective_date >' => $from])
            ->orderBy('effective_date')->orderBy('id')->get()->getResultArray();
    }

    public function forEmployee(array $employee): array
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id'])
            ->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function recentEvents(array $employee, array $kinds, int $limit): array
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id'])->whereIn('kind', $kinds)
            ->orderBy('id', 'DESC')->get($limit)->getResultArray();
    }

    public function append(array $employee, int $actor, string $kind, string $date, array $details): void
    {
        $this->insert([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
            'employee_id' => $employee['id'], 'actor_id' => $actor, 'created_at' => Administration::now(),
            'kind' => $kind, 'effective_date' => $date, 'details' => json_encode($details, JSON_THROW_ON_ERROR),
        ]);
    }

    public function hasExited(array $employee): bool
    {
        $latest = $this->inOrganization($employee)->where('employee_id', $employee['id'])
            ->whereIn('kind', ['exited', 'rehired'])->orderBy('id', 'DESC')->get(1)->getRowArray();
        return ($latest['kind'] ?? null) === 'exited';
    }

    public function currentExitDates(array $scope, ?array $employeeIds = null): array
    {
        $latest = $this->inOrganization($scope)->selectMax('id')
            ->whereIn('kind', ['exited', 'rehired'])->groupBy('employee_id');
        if ($employeeIds !== null) {
            $latest->whereIn('employee_id', $employeeIds ?: [0]);
        }
        $rows = $this->inOrganization($scope)->select('employee_id, effective_date')
            ->where('kind', 'exited')->whereIn('id', $latest)->get()->getResultArray();

        return array_column($rows, 'effective_date', 'employee_id');
    }

    public function latestProbationReview(array $employee, ?string $asOf = null): ?array
    {
        $query = $this->inOrganization($employee)->where('employee_id', $employee['id'])
            ->whereIn('kind', self::PROBATION_REVIEWS);
        if ($asOf !== null) {
            $query->where('effective_date <=', $asOf);
        }
        return $query->orderBy('id', 'DESC')->get(1)->getRowArray();
    }

    public function probationHistory(array $employee): array
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id'])
            ->whereIn('kind', self::PROBATION_REVIEWS)->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function currentProbationReviews(array $scope, ?array $employeeIds = null): array
    {
        $latest = $this->inOrganization($scope)->selectMax('id')
            ->whereIn('kind', self::PROBATION_REVIEWS)->groupBy('employee_id');
        if ($employeeIds !== null) {
            $latest->whereIn('employee_id', $employeeIds ?: [0]);
        }
        $rows = $this->inOrganization($scope)->whereIn('id', $latest)->get()->getResultArray();

        return array_column($rows, null, 'employee_id');
    }

    public function attendancePlacementSince(array $employee): ?string
    {
        $history = $this->inOrganization($employee)->select('kind, effective_date, details')
            ->where('employee_id', $employee['id'])->whereIn('kind', ['assignment', 'reactivated', 'rehired'])
            ->orderBy('effective_date', 'DESC')->orderBy('id', 'DESC')->get()->getResultArray();
        foreach ($history as $entry) {
            $changes = json_decode($entry['details'], true) ?: [];
            if ($entry['kind'] !== 'assignment' || isset($changes['branch_id'])) {
                return $entry['effective_date'];
            }
        }
        return null;
    }

    public function assignmentChanges(array $employee, ?array $before, int $actor, string $date): void
    {
        $changes = [];
        foreach (self::ASSIGNMENTS as $key) {
            $previous = (int) ($before[$key] ?? 0);
            $current = (int) ($employee[$key] ?? 0);
            if ($previous !== $current || $before === null) {
                $changes[$key] = ['from' => $previous ?: null, 'to' => $current ?: null];
            }
        }
        if ($changes !== []) {
            $this->append($employee, $actor, 'assignment', $date, $changes);
        }
    }
}
