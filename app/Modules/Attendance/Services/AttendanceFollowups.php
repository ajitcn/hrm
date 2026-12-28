<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceFollowupModel;
use App\Modules\Attendance\Models\AttendanceRosterModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class AttendanceFollowups
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function capture(int $company, DateTimeImmutable $now): int
    {
        if (! $this->db->tableExists('hr_attendance_followups')) {
            throw new DomainException('Apply the workspace migration before running attendance follow-ups.');
        }
        $scope = (new Administration($this->db))->scope($company, null);
        unset($scope['branch_id']);
        $roster = new AttendanceRosterModel($this->db);
        $followups = new AttendanceFollowupModel($this->db);
        $status = new AttendanceDayStatus($this->db);
        $captured = 0;
        $utc = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        foreach ($roster->branches($scope, null) as $branch) {
            $branchId = (int) $branch['id'];
            $local = $now->setTimezone(new DateTimeZone($branch['timezone']));
            $date = $local->format('Y-m-d');
            if ((int) $local->format('G') < 11 || $followups->forDay($scope, $branchId, $date) !== null) {
                continue;
            }
            $counts = ['waiting' => 0, 'absent' => 0, 'missing_checkout' => 0];
            $buckets = ['Awaiting Tap In' => 'waiting', 'Absent' => 'absent', 'Missing checkout' => 'missing_checkout'];
            $after = 0;
            do {
                $batch = $roster->branchBatch($scope, $branchId, $after);
                foreach ($batch as $employee) {
                    $after = (int) $employee['id'];
                    $daily = $status->evaluate($employee, $date, $now);
                    $bucket = $buckets[$daily['label']] ?? null;
                    if ($bucket !== null) {
                        ++$counts[$bucket];
                    }
                }
            } while (count($batch) === 100);
            $captured += (int) $followups->capture($scope, $branchId, $date, $counts + ['captured_at' => $utc]);
        }
        return $captured;
    }
}
