<?php

namespace App\Modules\Planner\Models;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeScheduleModel;
use App\Modules\Planner\Services\WorkforceAvailability;
use CodeIgniter\Model;
use DateTimeImmutable;
use DateTimeZone;

final class PlannerReadModel extends Model
{
    public function forOrganization(
        array $scope,
        array $org,
        mixed $requestedDate,
        mixed $requestedBranch,
        ?array $allowedBranches = null,
        string $view = 'week',
    ): array {
        $today = new DateTimeImmutable('today', new DateTimeZone($org['timezone']));
        $data['plannerToday'] = $today->format('Y-m-d');
        $data['plannerDate'] = is_string($requestedDate) && AttendanceDates::validDate($requestedDate)
            ? $requestedDate
            : $data['plannerToday'];
        $period = WorkforceAvailability::period($data['plannerDate'], $view);
        $data['period'] = $period;
        $branches = $this->db->table('hr_branches')->where($scope + ['archived_at' => null]);
        if ($allowedBranches !== null) {
            $branches->whereIn('id', $allowedBranches === [] ? [0] : $allowedBranches);
        }
        $data['plannerBranches'] = $branches->orderBy('name')->get()->getResultArray();
        $branchNames = array_column($data['plannerBranches'], 'name', 'id');
        $branch = filter_var($requestedBranch, FILTER_VALIDATE_INT) ?: 0;
        $data['plannerBranch'] = $branch;
        $data['plannerEmployees'] = [];
        if ($branchNames === [] || ($branch !== 0 && ! isset($branchNames[$branch]))) {
            return $data;
        }

        $branchIds = $branch === 0 ? array_keys($branchNames) : [$branch];
        $employees = $this->db->table('hr_employees')
            ->select('id, name, branch_id, department_id, shift_id, weekly_off_id, onboarding_profile')
            ->where($scope + ['active' => 1])
            ->whereIn('branch_id', $branchIds)
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->getResultArray();
        if ($employees === []) {
            return $data;
        }

        $catalog = $this->db->table('hr_org_catalog')
            ->where($scope)
            ->whereIn('kind', ['shift', 'weekly_off', 'department'])
            ->get()
            ->getResultArray();
        $masters = array_column($catalog, null, 'id');

        $versions = [];
        $scheduleModel = new EmployeeScheduleModel($this->db);
        $employeeIds = array_column($employees, 'id');
        foreach ($scheduleModel->versionsForOrganization($scope, $period['to'], $employeeIds) as $version) {
            $versions[$version['employee_id']][$version['effective_date']] = json_decode($version['assignments'], true);
        }
        $overrides = (new ShiftRosterModel($this->db))->forEmployees(
            $scope, $employeeIds, $branchIds, $period['from'], $period['to'],
        );

        foreach ($employees as $employee) {
            $profile = json_decode($employee['onboarding_profile'] ?? '', true);
            unset($employee['onboarding_profile']);
            $start = $profile['start_date'] ?? '';
            $employee['start'] = is_string($start) && AttendanceDates::validDate($start) ? $start : '';
            $employee['department'] = $masters[$employee['department_id']]['name'] ?? 'Unassigned';
            $employee['departmentKey'] = (string) ($employee['department_id'] ?: 'none');
            $fallback = [
                'shift' => $masters[$employee['shift_id']] ?? null,
                'weekly_off' => $masters[$employee['weekly_off_id']] ?? null,
            ];
            $history = $versions[$employee['id']] ?? [];
            $plans = [];
            foreach ($period['days'] as $date => $day) {
                $plan = $fallback;
                foreach ($history as $effective => $snapshot) {
                    if ($effective <= $date) {
                        $plan = $snapshot;
                        break;
                    }
                }
                $override = $overrides[$employee['id']][$employee['branch_id']][$date]['shift_snapshot'] ?? null;
                if ($override !== null) {
                    $plan['shift'] = json_decode($override, true, flags: JSON_THROW_ON_ERROR);
                }
                $plans[$date] = $plan;
            }
            $data['plannerEmployees'][] = $employee + [
                'branch' => $branchNames[$employee['branch_id']],
                'plans' => $plans,
            ];
        }

        return $data;
    }
}
