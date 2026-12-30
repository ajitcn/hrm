<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Attendance\Services\AttendanceRegister;
use App\Modules\Employees\Models\EmployeeScheduleModel;
use App\Modules\Employees\Services\WeeklyOffPattern;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Models\PolicyDefaultsModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;

final class PayrollWeeklyOff
{
    public function __construct(private BaseConnection $db)
    {
    }

    /** @return array<int, array<int, true>> Employee IDs mapped to scheduled days off in the payroll month. */
    public function days(array $scope, DateTimeImmutable $month, DateTimeImmutable $now, ?int $employee = null): array
    {
        return $this->calendar($scope, $month, $now, $employee)['off'];
    }

    /** Read both policies from one register pass so payroll uses the same dated sessions as HR. */
    public function calendar(
        array $scope,
        DateTimeImmutable $month,
        DateTimeImmutable $now,
        ?int $employee = null,
        ?array $sheet = null,
    ): array
    {
        $period = ['from' => $month->format('Y-m-d'), 'to' => $month->modify('last day of this month')->format('Y-m-d')];
        $off = $hours = $issues = $leaveReview = [];
        $evidence = $sheet === null ? null : json_decode($sheet['evidence_json'], true, flags: JSON_THROW_ON_ERROR);
        $individual = $employee !== null && $sheet !== null && ($evidence['leavePay'] ?? 'review') === 'review';
        if (! $individual && ! (new PolicyDefaultsModel($this->db))->hasHoursPolicy($scope, $period['to'])
            && ! (new EmployeeScheduleModel($this->db))->hasPatternBefore($scope, $period['to'], WeeklyOffPattern::SATURDAY_PRESET, $employee)) {
            return compact('off', 'hours', 'issues', 'leaveReview');
        }
        $branches = array_column((new OrganizationReadModel($this->db))->branches($scope), null, 'id');
        $receipts = $evidence['branches'] ?? null;
        foreach ((new AttendanceRegister($this->db))->rows($scope, $branches, $period, $now, $employee) as $row) {
            $id = $row['employeeId'];
            $day = (int) substr($row['date'], 8);
            if ($individual && $row['leave']) {
                $leaveReview[$id][$day] = true;
            }
            if ($row['presetWeeklyOff']) {
                $off[$id][$day] = true;
            }
            // A branch without reviewed activity cannot establish an unpaid absence.
            $verified = $receipts === null || PayrollAttendanceEvidence::verified($receipts[$row['branchId']]['status'] ?? null);
            if ($row['hoursIssue'] !== null) {
                $issues[$id][$day] = $row['hoursIssue'];
            }
            if ($verified && $row['absenceUnits'] !== null && $row['review'] === null) {
                $hours[$id][$day] = [
                    'comparison' => $row['hoursComparison'],
                    'code' => ['paid', 'absence_half', 'absence_full'][$row['absenceUnits']],
                    'leave' => $row['leave'], 'minutes' => $row['minutes'] ?? 0, 'status' => $row['status'],
                ];
            }
        }
        return compact('off', 'hours', 'issues', 'leaveReview');
    }
}
