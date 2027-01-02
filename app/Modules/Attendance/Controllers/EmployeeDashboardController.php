<?php

namespace App\Modules\Attendance\Controllers;

use App\Controllers\BaseController;
use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use App\Modules\Attendance\Models\AttendanceGeofenceModel;
use App\Modules\Attendance\Models\EmployeeAttendanceLocationModel;
use App\Modules\Attendance\Models\EmergencyCheckoutModel;
use App\Modules\Attendance\Services\Attendance as AttendanceService;
use App\Modules\Attendance\Services\AttendanceDashboardPresenter;
use App\Modules\Attendance\Services\AttendanceDayStatus;
use App\Modules\Attendance\Services\AttendanceGeofence;
use App\Modules\Attendance\Services\AttendanceLocationPeriod;
use App\Modules\Attendance\Services\MissedCheckout;
use App\Modules\Communications\Services\EmployeeRecognition;
use App\Modules\Communications\Services\WorkflowReminders;
use App\Modules\Duties\Models\FieldDutyModel;
use App\Modules\Employees\Models\EmployeeNumberModel;
use App\Modules\Employees\Models\EmployeeWorkBranchModel;
use App\Modules\Employees\Services\EmployeeDocuments;
use App\Modules\Employees\Services\EmployeePhoto;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Leave\Services\EmployeeLeaveProfilePresenter;
use App\Modules\Platform\Services\TenantEntitlements;
use App\Modules\Work\Services\WorkPresenter;
use App\Modules\Work\Services\WorkReportTasks;
use DateTimeImmutable;
use DateTimeZone;

final class EmployeeDashboardController extends BaseController
{
    public function index()
    {
        helper('form');
        $db = db_connect();
        $service = new AttendanceService($db);
        $employee = $service->employee((int) auth()->id());
        if ($employee === null) {
            return redirect()->to(site_url('workspace/branches'));
        }

        $now = new DateTimeImmutable();
        $summary = $service->dashboard($employee, $now);
        $workDate = $summary['date']->format('Y-m-d');
        $presenter = new AttendanceDashboardPresenter();
        $employeeNumber = $db->tableExists('hr_employee_numbers') ? (new EmployeeNumberModel($db))->assignedTo([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'], 'employee_id' => $employee['id'],
        ]) : null;
        $page = $presenter->prepare($employee, $summary, $service->recent($employee), $employeeNumber['number'] ?? null);
        $corrections = new AttendanceCorrectionModel($db);
        $page['correctionAlerts'] = [];
        if ($page['missedCheckout'] !== null) {
            $pending = $corrections->pendingForSession($employee, (int) $summary['open']['id']);
            if ($pending !== null) {
                $page['missedCheckout']['pending'] = true;
                $page['missedCheckout']['action'] = [
                    'label' => 'View correction request', 'href' => MissedCheckout::reviewUrl((int) $pending['id']), 'icon' => 'audit',
                ];
                $page['status'] = 'Awaiting HR approval';
            } else {
                $page['correctionAlerts'][] = [
                    'label' => 'Missed Tap Out · Request a correction', 'count' => 1,
                    'href' => $page['missedCheckout']['action']['href'],
                ];
            }
        }
        $pendingCount = $corrections->pendingCountForOwner($employee);
        if ($pendingCount > 0) {
            $page['correctionAlerts'][] = [
                'label' => 'My pending attendance corrections', 'count' => $pendingCount,
                'href' => site_url('my-attendance/corrections'),
            ];
        }
        if ((new EmployeePhoto($db))->visible($employee, false)) {
            $page['photoUrl'] = site_url('my-profile/photo');
        }
        $dayStatus = (new AttendanceDayStatus($db))->evaluate($employee, $workDate, $now);
        $page['dayStatus'] = $presenter->day($dayStatus);
        $page['attendanceAlerts'] = (new WorkflowReminders($db))->attendance($employee, $now, $dayStatus);
        $page['personalMilestones'] = $db->tableExists('hr_employee_thanks')
            ? (new EmployeeRecognition($db))->ownMilestones($employee, $now) : [];
        $page['leaveSummary'] = $presenter->leave((new LeaveRequestModel($db))->selfServiceSummary($employee, $workDate));
        $page['leaveBalances'] = (new EmployeeLeaveProfilePresenter($db))->prepare($employee, false, $employee['timezone'], null);
        $page['canOpenTasks'] = in_array('work', (new TenantEntitlements($db))->availableModules((int) $employee['tenant_id']), true);
        $page['key'] = bin2hex(random_bytes(16));
        $page['emergencyReports'] = array_map(static function (array $row) use ($employee, $now): array {
            $due = new DateTimeImmutable($row['report_due_at']);
            return [
                'sessionId' => (int) $row['session_id'], 'date' => $row['work_date'], 'late' => $due < $now,
                'due' => $due->setTimezone(new DateTimeZone($employee['timezone']))->format('d-m-Y, H:i T'),
            ];
        }, (new EmergencyCheckoutModel())->pending($employee));
        $work = new WorkReportTasks($db);
        $page['taskUpdateOptions'] = $summary['open'] === null || $page['missedCheckout'] !== null ? [] : array_map(static fn (array $update): array => $update + [
            'label' => $update['title'] . ' · ' . WorkPresenter::STATUS[$update['status']],
        ], $work->options($employee, $summary['open'], $now));
        $page['workReportTasks'] = $work->forReports($employee, array_column($page['recentSessions'], 'id'), (int) $employee['id']);
        $page['documentReminderCount'] = count(array_filter((new EmployeeDocuments($db))->forSelfService($employee), static fn (array $row): bool => $row['due']));
        $page['workBranches'] = [(int) $employee['branch_id'] => $employee['branch_name'] . ' (home)']
            + (new EmployeeWorkBranchModel())->usable($employee, $workDate)
            + (new FieldDutyModel())->attendanceBranches($employee, $workDate);
        $outBranch = (int) ($summary['open']['work_branch_id'] ?? $summary['open']['branch_id'] ?? $employee['branch_id']);
        $policies = (new AttendanceGeofenceModel())->forBranches($employee, array_unique([...array_keys($page['workBranches']), $outBranch]));
        $radii = [];
        foreach ($policies as $branch => $policy) {
            if ($policy['enabled']) {
                $radii[$branch] = AttendanceGeofence::radiusLabel((int) $policy['radius_m']);
            }
        }
        $page['workBranchRadii'] = $radii;
        $page['hasBranchLocationRules'] = array_intersect_key($radii, $page['workBranches']) !== [];
        $page['homeRadius'] = $radii[$employee['branch_id']] ?? '';
        $page['tapOutRadius'] = $radii[$outBranch] ?? '';
        $page['personalLocationRequired'] = (new EmployeeAttendanceLocationModel())->hasEnabled($employee, AttendanceLocationPeriod::utc($now));
        return $this->response->setHeader('Cache-Control', 'private, no-store')
            ->setBody(view('App\Modules\Attendance\Views\attendance', $page));
    }
}
