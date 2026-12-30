<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Attendance\Services\AttendanceMonthReview;
use App\Modules\Attendance\Services\AttendanceRegister;
use App\Modules\Organizations\Models\OrganizationReadModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;

final class PayrollDayAutomation
{
    public const LEAVE = ['review' => 'Review individually', 'paid' => 'Paid', 'unpaid' => 'Unpaid'];

    public function __construct(private BaseConnection $db)
    {
    }

    public function calculate(array $scope, array $snapshot, array $evidence, DateTimeImmutable $now, ?int $employee = null): array
    {
        $month = AttendanceMonthReview::start(substr($snapshot['month'], 0, 7), $snapshot['timezone']);
        $period = ['from' => $snapshot['month'], 'to' => $month->format('Y-m-t')];
        $branches = array_column((new OrganizationReadModel($this->db))->branches($scope), null, 'id');
        $records = [];
        foreach ((new AttendanceRegister($this->db))->rows($scope, $branches, $period, $now, $employee) as $row) {
            $id = $row['employeeId'];
            $day = (int) substr($row['date'], 8);
            $verified = PayrollAttendanceEvidence::verified($evidence['branches'][$row['branchId']]['status'] ?? null);
            $records[$id][$day] = isset($records[$id][$day])
                ? ['issue' => 'Multiple branches on the same day']
                : self::classify($row, $verified, $evidence['leavePay'] ?? 'review');
        }

        $results = [];
        foreach ($snapshot['people'] as $key => $person) {
            if ($employee !== null && ($person['draft'] || $employee !== (int) $person['id'])) {
                continue;
            }
            $results[$key] = self::allocation($month, $person, $records[$person['id']] ?? []);
        }
        return $results;
    }

    public static function classify(array $row, bool $verified, string $leavePay): array
    {
        if ($row['review'] !== null || $row['open'] || $row['hoursIssue'] !== null) {
            return ['issue' => $row['review'] ?? $row['hoursIssue'] ?? 'Open attendance session'];
        }
        $portion = $row['leavePortion'];
        $off = $row['presetWeeklyOff'] || $row['status'] === 'Weekly off';
        if ($portion !== null && ($off || $row['holiday'] || ($portion === 'full' && $row['firstIn'] !== null))) {
            return ['issue' => 'Leave overlaps work or a day off'];
        }
        if ($off || $row['holiday']) {
            // Only preset weekly offs use the special code accepted by the existing payroll lock.
            return ['code' => $row['presetWeeklyOff'] ? 'weekly_off' : 'paid'];
        }
        if ($portion !== null && ! in_array($leavePay, ['paid', 'unpaid'], true)) {
            return ['issue' => 'Confirm approved leave pay'];
        }
        $unpaid = $portion !== null && $leavePay === 'unpaid';
        if ($portion === 'full') {
            return ['code' => $unpaid ? 'leave_full' : 'paid'];
        }

        // Never infer an unpaid absence from an empty, unreviewed branch.
        $units = $row['absenceUnits'] ?? match ($row['status']) {
            'Present' => 0,
            'Absent' => $portion === null ? 2 : 1,
            default => null,
        };
        if (! $verified || $units === null || ($row['firstIn'] !== null && ! $row['minutes'])) {
            return ['issue' => 'Attendance needs verification'];
        }
        if ($unpaid) {
            return ['code' => $units === 0 ? 'leave_half' : 'split'];
        }
        return ['code' => ['paid', 'absence_half', 'absence_full'][$units]];
    }

    public static function allocation(DateTimeImmutable $month, array $person, array $records): array
    {
        $days = $issues = [];
        if ($person['draft'] || ! $person['joined']) {
            return ['days' => [], 'issues' => [$person['draft'] ? 'Account setup pending' : 'Joining date missing']];
        }
        for ($day = 1; $day <= (int) $month->format('t'); $day++) {
            $date = $month->format('Y-m-') . sprintf('%02d', $day);
            $record = $records[$day] ?? null;
            if ($date < $person['joined'] && $record === null) {
                $days[$day] = 'outside';
            } elseif ($date < $person['joined'] || ! isset($record['code'])) {
                $issues[$day] = $record['issue'] ?? 'Check employment dates or missing attendance';
            } else {
                $days[$day] = $record['code'];
            }
        }
        $result = compact('days', 'issues');
        if (! $issues) {
            ksort($days);
            $result['values'] = (new PayrollAttendanceDays())->allocation($month, false, ['mode' => 'include', 'days' => $days]);
        }
        return $result;
    }
}
