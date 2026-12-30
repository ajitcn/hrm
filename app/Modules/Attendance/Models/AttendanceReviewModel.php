<?php

namespace App\Modules\Attendance\Models;

use CodeIgniter\Model;
use CodeIgniter\Database\BaseBuilder;
use DateTimeImmutable;
use DateTimeZone;

final class AttendanceReviewModel extends Model
{
    public const STATUSES = [
        'open' => 'Open sessions',
        'missing' => 'Missing Tap Out',
        'closed' => 'Completed or corrected',
        'corrected' => 'Corrected only',
    ];

    private const PAGE_SIZE = 25;

    private function branches(array $scope, ?array $branchIds): BaseBuilder
    {
        $query = $this->db->table('hr_branches')->where($scope);
        // An empty allowlist must never turn into an organization-wide query.
        if ($branchIds !== null) {
            $query->whereIn('id', $branchIds === [] ? [0] : $branchIds);
        }
        return $query;
    }

    public function todayByBranch(array $scope, DateTimeImmutable $now, ?array $branchIds = null): array
    {
        $branches = $this->branches($scope, $branchIds)->select('id, name, timezone')
            ->where('archived_at', null)->orderBy('name')->get()->getResultArray();
        if ($branches === []) {
            return [];
        }

        $zones = [];
        foreach ($branches as &$branch) {
            $branch['date'] = $now->setTimezone(new DateTimeZone($branch['timezone']))->format('Y-m-d');
            $zones[$branch['date']][] = $branch['id'];
        }
        unset($branch);

        $query = $this->db->table('hr_attendance_sessions')->select('branch_id')
            ->select('COUNT(DISTINCT employee_id) AS recorded', false)
            ->select('COUNT(DISTINCT CASE WHEN open_slot = 1 THEN employee_id END) AS open_count', false)
            ->where($scope)->groupStart();
        foreach ($zones as $date => $ids) {
            $query->orGroupStart()->where('work_date', $date)->whereIn('branch_id', $ids)->groupEnd();
        }
        $counts = array_column($query->groupEnd()->groupBy('branch_id')->get()->getResultArray(), null, 'branch_id');
        foreach ($branches as &$branch) {
            $branch['recorded'] = (int) ($counts[$branch['id']]['recorded'] ?? 0);
            $branch['openCount'] = (int) ($counts[$branch['id']]['open_count'] ?? 0);
        }
        return $branches;
    }

    /** One lookup for the visible page. A pending request reserves the entire employee work date. */
    public function correctionCandidates(array $scope, ?array $branches, array $ids): array
    {
        if ($ids === [] || $branches === []) {
            return [];
        }
        $query = $this->db->table('hr_attendance_sessions s')
            ->select('s.id, s.employee_id, s.branch_id, s.work_date, s.in_utc, s.out_utc, s.timezone, e.user_id, e.name, e.branch_id AS home')
            ->select('p.id AS pending, p.branch_id AS pending_branch')
            ->join('hr_employees e', 'e.id = s.employee_id AND e.company_id = s.company_id AND e.tenant_id = s.tenant_id')
            ->join('hr_attendance_corrections p', 'p.tenant_id = s.tenant_id AND p.company_id = s.company_id'
                . ' AND p.employee_id = s.employee_id AND p.work_date = s.work_date AND p.pending_slot = 1', 'left')
            ->where(['s.tenant_id' => $scope['tenant_id'], 's.company_id' => $scope['company_id'], 'e.active' => 1])
            ->whereIn('s.id', $ids);
        if ($branches !== null) {
            $query->whereIn('s.branch_id', $branches)->whereIn('e.branch_id', $branches);
        }
        return $query->get()->getResultArray();
    }

    public function listing(array $scope, array $input, bool $export = false, ?array $branchIds = null): array
    {
        $branch = filter_var($input['branch'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: '';
        $search = is_string($input['q']) ? mb_substr(trim($input['q']), 0, 100) : '';
        $date = is_string($input['date']) ? $input['date'] : '';
        if (! preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $date = '';
        }
        if ($export && $date === '') {
            throw new \DomainException('Select a valid work date to export attendance.');
        }
        $statusInput = $input['status'] ?? null;
        $status = is_string($statusInput) && isset(self::STATUSES[$statusInput]) ? $statusInput : '';
        $page = min(100000, filter_var($input['page'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1);

        $taps = $this->db->table('hr_attendance_sessions s')
            ->select('s.id AS sort_id, s.branch_id, s.work_date, s.in_utc, s.out_utc, s.open_slot, s.timezone, s.work_report')
            ->select('e.name AS employee, n.number AS employee_number, b.name AS branch_name, c.in_utc AS corrected_in_utc, c.out_utc AS corrected_out_utc')
            ->join('hr_attendance_corrections c', 'c.session_id = s.id AND c.tenant_id = s.tenant_id AND c.company_id = s.company_id'
                . ' AND c.employee_id = s.employee_id AND c.approved_slot = 1', 'left')
            ->join('hr_employees e', 'e.id = s.employee_id AND e.tenant_id = s.tenant_id AND e.company_id = s.company_id')
            ->join('hr_employee_numbers n', 'n.employee_id = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id', 'left')
            ->join('hr_branches b', 'b.id = s.branch_id AND b.tenant_id = s.tenant_id AND b.company_id = s.company_id')
            ->where(['s.tenant_id' => $scope['tenant_id'], 's.company_id' => $scope['company_id']]);
        $approvedWithoutTaps = $this->db->table('hr_attendance_corrections c')
            ->select('c.id AS sort_id, c.branch_id, c.work_date')
            ->select('NULL AS in_utc, NULL AS out_utc, NULL AS open_slot', false)
            ->select('c.timezone')->select('NULL AS work_report', false)
            ->select('e.name AS employee, n.number AS employee_number, b.name AS branch_name, c.in_utc AS corrected_in_utc, c.out_utc AS corrected_out_utc')
            ->join('hr_employees e', 'e.id = c.employee_id AND e.tenant_id = c.tenant_id AND e.company_id = c.company_id')
            ->join('hr_employee_numbers n', 'n.employee_id = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id', 'left')
            ->join('hr_branches b', 'b.id = c.branch_id AND b.tenant_id = c.tenant_id AND b.company_id = c.company_id')
            ->where([
                'c.tenant_id' => $scope['tenant_id'], 'c.company_id' => $scope['company_id'],
                'c.session_id' => null, 'c.approved_slot' => 1,
            ]);
        // Restrict both sources before pagination or export. Malformed deep links must never broaden the list.
        $employee = $input['employee'] ?? '';
        if ($employee !== '') {
            $employee = \App\Libraries\RecordQuery::positiveId($employee) ?? 0;
            $taps->where('s.employee_id', $employee);
            $approvedWithoutTaps->where('c.employee_id', $employee);
        }
        $query = $this->db->newQuery()->fromSubquery($taps->unionAll($approvedWithoutTaps), 'attendance_results');
        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds === [] ? [0] : $branchIds);
        }
        if ($branch !== '') {
            $query->where('branch_id', $branch);
        }
        if ($search !== '') {
            $query->groupStart()->like('employee', $search)->orLike('employee_number', $search)->groupEnd();
        }
        if ($date !== '') {
            $query->where('work_date', $date);
        }
        if ($status === 'corrected') {
            $query->where('corrected_out_utc !=', null);
        } elseif ($status === 'closed') {
            $query->groupStart()->where('out_utc !=', null)->orWhere('corrected_out_utc !=', null)->groupEnd();
        } elseif ($status === 'open') {
            $query->where('open_slot', 1);
        } elseif ($status === 'missing') {
            $query->where(['open_slot' => null, 'out_utc' => null, 'corrected_out_utc' => null]);
        }
        $query->orderBy('work_date', 'DESC')->orderBy('sort_id', 'DESC')->orderBy('in_utc', 'DESC');
        if ($export) {
            $records = $query->get(5001)->getResultArray();
            if (count($records) > 5000) {
                throw new \DomainException('Select a branch or narrow the employee filter to export up to 5,000 sessions.');
            }
            return $records;
        }
        $records = $query->get(self::PAGE_SIZE + 1, ($page - 1) * self::PAGE_SIZE)->getResultArray();

        return [
            'sessions' => array_slice($records, 0, self::PAGE_SIZE),
            'attendanceBranches' => $this->branches($scope, $branchIds)->select('id, name, archived_at')
                ->orderBy('name')->get()->getResultArray(),
            'attendanceFilters' => ['branch' => $branch, 'q' => $search, 'date' => $date, 'status' => $status, 'employee' => $employee],
            'attendancePage' => $page, 'attendanceHasMore' => count($records) > self::PAGE_SIZE,
        ];
    }
}
