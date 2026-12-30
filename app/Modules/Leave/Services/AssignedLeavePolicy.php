<?php

declare(strict_types=1);

namespace App\Modules\Leave\Services;

use App\Modules\Employees\Models\EmployeeScheduleModel;
use App\Modules\Leave\Models\LeavePolicyModel;
use App\Modules\Organizations\Services\PolicyDefaults;
use CodeIgniter\Database\BaseConnection;

final class AssignedLeavePolicy
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function resolve(array $employee, string $date, bool $draft = false): ?array
    {
        $model = new LeavePolicyModel($this->db);
        if (!$model->configured($employee)) {
            return null;
        }
        $policy = (int) ($employee['leave_id'] ?? 0);
        $since = '';
        if (isset($employee['id'])) {
            $owner = $draft ? 'onboarding_id' : 'employee_id';
            $schedule = (new EmployeeScheduleModel($this->db, onboarding: $draft))
                ->latestForEmployee([$owner => $employee['id']] + $employee, $date);
            // Reconstruct older periods for accrual catch-up. A later profile change supersedes an older schedule.
            foreach ($draft ? [] : $model->assignments($employee) as $change) {
                $diff = json_decode($change['details'], true, flags: JSON_THROW_ON_ERROR)['leave_id'];
                if ($change['effective_date'] <= $date) {
                    $since = $change['effective_date'];
                    $policy = (int) $diff['to'];
                    break;
                }
                $policy = (int) $diff['from'];
            }
            if ($schedule && $schedule['effective_date'] >= $since) {
                $assignments = json_decode($schedule['assignments'], true, flags: JSON_THROW_ON_ERROR);
                if (array_key_exists('leave', $assignments)) {
                    $policy = (int) ($assignments['leave']['id'] ?? 0);
                    $since = $schedule['effective_date'];
                }
            }
        }
        $row = $model->revision($employee, $policy, $date);
        if ($row !== null) {
            $row['effective_date'] = max($since, $row['effective_date']);
        }
        return $row;
    }

    public function defaults(array $employee, string $date): array
    {
        $base = (new PolicyDefaults($this->db))->onDate($employee, (int) $employee['branch_id'], 'leave', $date);
        $policy = $this->resolve($employee, $date)['settings'] ?? [];
        return $policy + $base;
    }

    public static function creditRule(?array $policy, int $type, string $kind): ?array
    {
        $row = $policy['settings']['types'][$type] ?? [];
        $rule = $row[$kind] ?? null;
        if (($row['access'] ?? '') === 'deny') {
            $rule = ['mode' => 'disabled'];
        }
        if ($rule === null) {
            return null;
        }
        return ['id' => $policy['id'], 'effective_date' => $policy['effective_date'],
            'policy_id' => $policy['policy_id'], 'settings' => $rule + ['scheduled' => true]];
    }
}
