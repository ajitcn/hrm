<?php

namespace App\Modules\Organizations\Services;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Models\AccessAuditModel;
use DateTimeImmutable;
use DateTimeZone;

final class ChangeReasonHistory
{
    // Reasons from confidential cases, private records and conversations stay on those records.
    private const AREAS = [
        'employee' => ['Employee records', 'employees'],
        'employee_offboarding' => ['Offboarding', 'employees'],
        'employee_asset' => ['Employee assets', 'employees'],
        // A work branch can differ from the audit branch. Branch HR sees these reasons on the assignment itself.
        'employee_work_branch' => ['Employee work branches', 'audit'],
        'employee_schedule' => ['Employee work schedules', 'employees'],
        'employee_onboarding' => ['Employee onboarding', 'employees'],
        'onboarding_schedule' => ['Onboarding schedules', 'employees'],
        'employee_document' => ['Employee documents', 'employee_documents'],
        'profile' => ['Profile requests', 'employees'],
        'training' => ['Training assignments', 'training'],
        'training_course' => ['Training courses', 'training'],
        'attendance' => ['Attendance', 'attendance'],
        'attendance_correction' => ['Attendance corrections', 'attendance'],
        'attendance_month' => ['Attendance month-end', 'attendance'],
        'attendance_location' => ['Attendance locations and requests', 'attendance_location'],
        'employee_attendance_location' => ['Employee attendance locations', 'attendance_location'],
        'attendance_leave' => ['Attendance leave entries', 'attendance'],
        'overtime' => ['Overtime', 'attendance'],
        'wfh' => ['Work from home', 'attendance'],
        'leave' => ['Leave requests', 'leave'],
        'leave_balance' => ['Leave balances', 'leave'],
        'leave_credit' => ['Leave credits', 'leave'],
        'leave_rule' => ['Leave rules', 'leave'],
        'leave_type' => ['Leave types', 'leave'],
        'leave_holiday' => ['Holidays', 'leave'],
        'floating_holiday' => ['Floating holidays', 'leave'],
        'calendar_event' => ['Calendar events', 'leave'],
        'policy_defaults' => ['Work and leave defaults', ['settings', 'branch_defaults']],
        'shift_roster' => ['Shift roster', 'roster'],
        'work_project' => ['Projects', 'tasks'],
        'work_task' => ['Team tasks', 'tasks'],
        'timesheet' => ['Timesheets', 'tasks'],
        'field_duty' => ['Field duties', 'duties'],
        'expense_claim' => ['Expense claims', 'expenses'],
        'announcement' => ['Announcements', 'announcements'],
        'performance_review' => ['Performance reviews', 'performance_view'],
        'employee_advance' => ['Employee advances', 'payroll_inputs'],
        'employee_deduction' => ['Employee deductions', 'payroll_inputs'],
        'employee_payslip' => ['Employee payslips', 'payroll_inputs'],
        'tax_certificate' => ['Tax certificates', 'payroll_inputs'],
        'payroll_input' => ['Payroll inputs', 'audit'],
        'payroll_draft' => ['Payroll preparation', 'audit'],
        'payroll_calculation' => ['Payroll calculations', 'audit'],
        'payroll_run' => ['Final payroll', 'audit'],
        'payroll_attendance' => ['Payroll attendance reconciliation', 'audit'],
        'payroll_statutory' => ['Statutory payroll', 'audit'],
        'payroll_statutory_amounts' => ['Statutory reconciliation', 'audit'],
        'payroll_bank_layout' => ['Payroll bank layouts', 'audit'],
        'payroll_bank_file' => ['Payroll bank files', 'audit'],
        'payroll_filing' => ['Payroll filing', 'audit'],
        'payroll_bangladesh' => ['Bangladesh payroll', 'audit'],
        'salary_loan' => ['Salary loans', 'audit'],
        'exit_settlement' => ['Exit settlement', 'payroll_inputs'],
    ];

    private const ACTION_LABELS = [
        'employee.exited' => 'Exit recorded',
        'attendance.offboarding_checkout' => 'Offboarding Tap Out',
        'attendance.tap_out_blocked' => 'Tap Out blocked after midnight',
        'attendance.tap_in_resumed' => 'Tap In while previous correction awaits review',
        'attendance_correction.requested' => 'Attendance correction requested',
        'attendance_correction.approved' => 'Attendance correction approved',
        'attendance_correction.rejected' => 'Attendance correction rejected',
        'employee_offboarding.notice' => 'Resignation recorded',
        'employee_offboarding.review' => 'Notice and clearance updated',
        'employee_offboarding.withdraw' => 'Resignation withdrawn',
        'employee_offboarding.settlement' => 'Settlement status updated',
    ];

    public function areas(array $access, ?array $historyBranches): array
    {
        $areas = [];
        foreach (self::AREAS as $area => [$label, $permission]) {
            $branches = AdminAccess::intersectBranches($historyBranches, AdminAccess::branchesFor($access, $permission));
            if ($branches !== []) {
                $areas[$area] = ['label' => $label, 'branches' => $branches];
            }
        }
        return $areas;
    }

    public function directory(array $records, array $filters, array $areas, DateTimeZone $zone, int $page): array
    {
        $rows = [];
        foreach (array_slice($records, 0, AccessAuditModel::PAGE_SIZE) as $record) {
            [$area, $action] = array_pad(explode('.', $record['action'], 2), 2, '');
            $label = self::ACTION_LABELS[$record['action']] ?? ucfirst(str_replace(['_', '.'], ' ', $action));
            $time = (new DateTimeImmutable($record['occurred_at'], new DateTimeZone('UTC')))->setTimezone($zone);
            $actor = (int) $record['actor_id'] === 0 ? 'System' : ($record['actor_name'] ?? 'User #' . $record['actor_id']);
            $rows[] = [
                'name' => $label, 'subtitle' => $areas[$area]['label'],
                'cells' => [
                    ['date' => $time->format(DATE_ATOM), 'dateLabel' => $time->format('d-m-Y, H:i T')],
                    $actor, $record['branch_name'] ?? ($record['branch_id'] === null ? 'Organization-wide' : 'Branch #' . $record['branch_id']),
                    '#' . $record['subject_id'], $record['reason'],
                ],
            ];
        }
        $active = array_filter($filters, static fn (string $value): bool => $value !== '');
        return [
            'eventTypes' => array_map(static fn (array $area): string => $area['label'], $areas),
            'activeFilterCount' => count($active),
            'pager' => ['page' => $page, 'more' => count($records) > AccessAuditModel::PAGE_SIZE, 'filters' => ['view' => 'changes'] + $active],
            'collection' => [
                'key' => 'change-reasons', 'heading' => 'Change reasons', 'nameColumn' => 'Change',
                'columns' => ['Recorded at', 'Actor', 'Scope', 'Record', 'Reason'],
                'rows' => $rows, 'readOnly' => true, 'responsiveRows' => true,
                'meta' => RecordQuery::countLabel(count($rows), count($rows), 'change', 'changes') . ' · ' . $zone->getName(),
                'empty' => 'No saved reasons match these filters.',
            ],
        ];
    }
}
