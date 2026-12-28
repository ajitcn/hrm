<?php

namespace App\Modules\Communications\Services;

use App\Modules\Attendance\Services\AttendanceDayStatus;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Payroll\Models\EmployeePayslipModel;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Models\TaxCertificateModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class WorkflowReminders
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function forEmployee(array $employee, DateTimeImmutable $now): array
    {
        $alerts = $this->attendance($employee, $now);
        $since = $now->setTimezone(new DateTimeZone('UTC'))->modify('-7 days')->format('Y-m-d\TH:i:s\Z');
        foreach ((new LeaveRequestModel($this->db))->recentDecisions($employee, $since) as $leave) {
            $dates = $leave['start_date'] === $leave['end_date'] ? $leave['start_date'] : $leave['start_date'] . ' to ' . $leave['end_date'];
            $alerts[] = ['label' => 'Leave ' . $leave['status'] . ' · ' . $dates, 'url' => site_url('my-leave')];
        }
        $payslips = (new EmployeePayslipModel($this->db))->publishedSince($employee, $since);
        if ((new PayrollFinalRunModel($this->db))->ready()) {
            $payslips += (new PayrollFinalEmployeeModel($this->db))->publishedSince($employee, $since);
        }
        if ($payslips > 0) {
            $alerts[] = ['label' => 'Recently published payslips', 'url' => site_url('my-payslips'), 'count' => $payslips];
        }
        if ($this->db->tableExists('hr_employee_tax_certificates')) {
            $certificates = (new TaxCertificateModel($this->db))->publishedSince($employee, $since);
            if ($certificates > 0) {
                $alerts[] = ['label' => 'Recently published tax certificates', 'url' => site_url('my-tax-certificates'), 'count' => $certificates];
            }
        }
        return $alerts;
    }

    public function attendance(array $employee, DateTimeImmutable $now, ?array $todayStatus = null): array
    {
        $local = $now->setTimezone(new DateTimeZone($employee['timezone']));
        $status = new AttendanceDayStatus($this->db);
        $todayStatus ??= $status->evaluate($employee, $local->format('Y-m-d'), $now);
        $yesterday = $status->evaluate($employee, $local->modify('-1 day')->format('Y-m-d'), $now);
        $alerts = [];
        $timestamp = $now->getTimestamp();
        // The prior shift may still be open after midnight.
        foreach ([$todayStatus, $yesterday] as $day) {
            $label = match (true) {
                $day['label'] === 'Scheduled' && $timestamp >= $day['startsAt'] - 600 => 'Your shift starts soon',
                $day['label'] === 'Awaiting Tap In' => 'Tap In for your scheduled shift',
                $day['label'] === 'Clocked in' && $day['endsAt'] !== null && $timestamp >= $day['endsAt'] - 600 => 'Your scheduled shift is ending',
                $day['label'] === 'Missing checkout' => 'Follow up on a missing Tap Out',
                default => null,
            };
            if ($label !== null) {
                $alerts[$label] = ['label' => $label, 'url' => site_url('my-attendance')];
            }
        }
        return array_values($alerts);
    }
}
