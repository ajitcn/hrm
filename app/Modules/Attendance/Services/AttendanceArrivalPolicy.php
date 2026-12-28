<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\PolicyDefaults;
use CodeIgniter\Database\BaseConnection;

final class AttendanceArrivalPolicy
{
    private array $work = [];
    private array $shifts = [];

    public function minimumHours(array $record, int $branch, string $date): ?array
    {
        return $this->workDefaults($record, $branch, $date)['minimum_hours'] ?? null;
    }

    public function __construct(private BaseConnection $db)
    {
    }

    public function graceMinutes(array $record, int $branch, string $date): int
    {
        return (int) ($this->workDefaults($record, $branch, $date)['late_grace_minutes'] ?? 0);
    }

    public function defaultShift(array $record, int $branch, string $date): ?array
    {
        $id = $this->workDefaults($record, $branch, $date)['shift_id'] ?? null;
        if ($id === null) {
            return null;
        }

        $scope = array_intersect_key($record, ['tenant_id' => true, 'company_id' => true]);
        $shifts = $this->shifts[$scope['tenant_id']][$scope['company_id']] ??= array_column(
            (new OrganizationReadModel($this->db))->shiftOptions($scope), null, 'id',
        );
        return $shifts[$id] ?? null;
    }

    private function workDefaults(array $record, int $branch, string $date): array
    {
        return $this->work[$record['tenant_id']][$record['company_id']][$branch][$date]
            ??= (new PolicyDefaults($this->db))->onDate($record, $branch, 'work', $date);
    }
}
