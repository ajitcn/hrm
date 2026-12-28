<?php

namespace App\Modules\Attendance\Models;

use App\Models\OrganizationScopedModel;
use App\Modules\Attendance\Services\MissedCheckout;
use CodeIgniter\Database\BaseBuilder;
use DateTimeImmutable;

final class AttendanceSessionModel extends OrganizationScopedModel
{
    protected $table = 'hr_attendance_sessions';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'branch_id', 'work_branch_id', 'employee_id', 'timezone', 'work_date',
        'in_utc', 'out_utc', 'in_key', 'out_key', 'open_slot', 'work_report',
        'in_geofence_id', 'in_employee_location_id', 'in_distance_m', 'in_accuracy_m',
    ];

    private function forEmployee(array $employee): BaseBuilder
    {
        return $this->inOrganization($employee)->where('hr_attendance_sessions.employee_id', $employee['id']);
    }

    public function openFor(array $employee): ?array
    {
        return $this->forEmployee($employee)->where('open_slot', 1)->get()->getRowArray();
    }

    public function recentFor(array $employee): array
    {
        return $this->forEmployee($employee)
            ->select('hr_attendance_sessions.*, c.in_utc AS corrected_in_utc, c.out_utc AS corrected_out_utc, b.name AS work_branch_name')
            ->join('hr_branches b', 'b.id = hr_attendance_sessions.work_branch_id AND b.tenant_id = hr_attendance_sessions.tenant_id'
                . ' AND b.company_id = hr_attendance_sessions.company_id', 'left')
            ->join('hr_attendance_corrections c', 'c.session_id = hr_attendance_sessions.id AND c.tenant_id = hr_attendance_sessions.tenant_id'
                . ' AND c.company_id = hr_attendance_sessions.company_id AND c.employee_id = hr_attendance_sessions.employee_id'
                . ' AND c.approved_slot = 1', 'left')
            ->orderBy('hr_attendance_sessions.id', 'DESC')->get(15)->getResultArray();
    }

    public function forPeriod(array $employee, string $start, string $end, ?int $branch = null): array
    {
        $query = $this->forEmployee($employee)->select('id, branch_id, work_date, in_utc, out_utc, timezone, open_slot');
        if ($branch !== null) {
            $query->where('branch_id', $branch);
        }
        return $query
            ->where('work_date >=', $start)->where('work_date <=', $end)->orderBy('in_utc')->get()->getResultArray();
    }

    public function latestCheckout(array $employee): ?string
    {
        return $this->forEmployee($employee)->select('out_utc')->where('out_utc !=', null)
            ->orderBy('out_utc', 'DESC')->get(1)->getRowArray()['out_utc'] ?? null;
    }

    public function hasTapIn(array $employee, string $key): bool
    {
        return $this->forEmployee($employee)->where('in_key', $key)->countAllResults() > 0;
    }

    public function findForEmployee(array $employee, int $id): ?array
    {
        return $this->forEmployee($employee)->where('id', $id)->get()->getRowArray();
    }

    public function releaseOpenSlot(array $employee, int $id): void
    {
        // The original punch remains available for correction and audit.
        $this->forEmployee($employee)->where(['id' => $id, 'open_slot' => 1])->update(['open_slot' => null]);
    }

    public function overlappingSession(array $employee, string $start, string $end, ?int $except): ?array
    {
        $query = $this->db->table('hr_attendance_sessions s')
            ->join('hr_attendance_corrections c', 'c.session_id = s.id AND c.tenant_id = s.tenant_id AND c.company_id = s.company_id'
                . ' AND c.employee_id = s.employee_id AND c.approved_slot = 1', 'left')
            ->select('s.work_date, s.timezone, COALESCE(c.in_utc, s.in_utc) AS effective_in, COALESCE(c.out_utc, s.out_utc) AS effective_out', false)
            ->where(['s.tenant_id' => $employee['tenant_id'], 's.company_id' => $employee['company_id'], 's.employee_id' => $employee['id']])
            ->where('COALESCE(c.in_utc, s.in_utc) <', $end)
            ->groupStart()->where('COALESCE(c.out_utc, s.out_utc) >', $start)
                ->orWhere('COALESCE(c.out_utc, s.out_utc) IS NULL', null, false)->groupEnd();
        if ($except !== null) {
            $query->where('s.id !=', $except);
        }
        $startInstant = new DateTimeImmutable($start);
        foreach ($query->orderBy('effective_in')->get()->getResultArray() as $session) {
            // A missing checkout occupies its original work date. Recorded end times still count across dates.
            if ($session['effective_out'] !== null || ! MissedCheckout::expired($session, $startInstant)) {
                return $session;
            }
        }
        return null;
    }

    public function closeIfOpen(array $employee, int $id, string $time, string $key, string $report, array $evidence = []): bool
    {
        // Compare the open slot at write time so simultaneous requests cannot both close it.
        $this->forEmployee($employee)->where(['id' => $id, 'open_slot' => 1])->update([
            'out_utc' => $time, 'out_key' => $key, 'open_slot' => null, 'work_report' => $report,
        ] + $evidence);
        return $this->db->affectedRows() === 1;
    }

    public function addEmergencyReport(array $employee, int $id, string $report): bool
    {
        $this->forEmployee($employee)->where(['id' => $id, 'work_report' => '', 'out_utc !=' => null])
            ->update(['work_report' => $report]);
        return $this->db->affectedRows() === 1;
    }
}
