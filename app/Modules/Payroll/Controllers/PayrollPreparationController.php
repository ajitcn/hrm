<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Models\AttendanceMonthReviewModel;
use App\Modules\Attendance\Services\AttendanceMonthReview;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Payroll\Models\PayrollInputModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Models\PayrollApplicabilityModel;
use App\Modules\Payroll\Models\PayrollPreparationModel;
use App\Modules\Payroll\Models\PayrollStatutoryPolicyModel;
use App\Modules\Payroll\Services\PayrollApplicability;
use App\Modules\Payroll\Services\PayrollPreparation;
use App\Modules\Payroll\Services\PayrollPreparationPresenter;
use App\Modules\Payroll\Services\PayrollPaySummary;
use App\Modules\Payroll\Services\PayrollWorkflow;
use App\Modules\Payroll\Services\PayrollStatutoryPolicies;
use App\Modules\Payroll\Services\PayrollQuickStart;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PayrollPreparationController extends PayrollOrganizationController
{
    public function index(int $companyId)
    {
        return $this->directory($companyId, false);
    }

    public function salaries(int $companyId)
    {
        return $this->directory($companyId, true);
    }

    private function directory(int $companyId, bool $salaries)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }

        $path = "organization/$companyId/payroll/" . ($salaries ? 'salaries' : 'preparation');
        $settings = PayrollStatutoryPolicies::supports($org) && (new PayrollApplicabilityModel())->ready();
        $presenter = new PayrollPreparationPresenter($path, $companyId, $salaries, $settings);
        $filters = $presenter->filters($this->request->getGet());
        $db = db_connect();
        $branches = array_column((new OrganizationReadModel($db))->branches($scope), null, 'id');
        [$attendance, $companyAttendance] = $salaries ? [null, false] : $this->attendanceBranches($companyId, $branches, $permissions);
        if ($filters['view'] === 'attendance' && $attendance === null) {
            return $this->denied();
        }
        $choices = $filters['view'] === 'attendance' ? $attendance : $branches;
        $selection = $this->request->getGet('branch');
        $branch = RecordQuery::positiveId($selection);
        if ($selection !== '' && $selection !== null && ($branch === null || ! isset($choices[$branch]))) {
            return $this->denied();
        }

        $zone = new DateTimeZone($org['timezone']);
        $default = new DateTimeImmutable('first day of this month', $zone);
        $requestedMonth = $this->request->getGet('month');
        $month = $requestedMonth === null || $requestedMonth === '' ? $default : PayrollPreparation::month($requestedMonth, $zone);
        if ($month === null) {
            return redirect()->to(site_url($path))->with('admin_error', 'Choose a valid payroll month.');
        }

        if (! $salaries && $this->request->getGet('view') === 'summary') {
            try {
                $this->payrollAttendanceAccess($companyId);
            } catch (DomainException) {
                return $this->denied();
            }
            $period = $month->format('Y-m');
            $companyPermissions = AdminAccess::organizationAccess((int) auth()->id(), $org)['company'];
            $progress = (new PayrollWorkflow($db))->progress($org, $companyPermissions, $period);
            $filters['view'] = 'summary';
            $filters['status'] = '';
            try {
                if (! $progress['calculation']) {
                    throw new DomainException('Save a calculation for this month before opening the employee pay summary.');
                }
                $content = (new PayrollPaySummary($db))->report($scope, $month->format('Y-m-d'), $progress, $branch, $filters['q']);
                $content['sourceLinks'] = [
                    'Review payable days' => site_url("organization/$companyId/payroll/drafts/{$progress['draft']}/attendance"),
                    'Attendance register' => site_url("organization/$companyId/attendance/register") . '?' . http_build_query(['month' => $period, 'branch' => $branch, 'view' => 'grid']),
                    'Leave calendar' => site_url("organization/$companyId/leave") . '?' . http_build_query(['calendar_month' => $period, 'calendar_branch' => $branch]),
                ];
            } catch (DomainException | \JsonException $error) {
                return redirect()->to(site_url($path) . '?month=' . $period)
                    ->with('admin_error', $error instanceof DomainException ? $error->getMessage() : 'Unable to verify the saved payroll data.');
            }
            return $this->page(compact('org', 'permissions') + [
                'section' => 'payroll-preparation', 'pageTitle' => 'Employee pay summary',
                'pageDescription' => 'Payable days include paid time off. Unpaid days combine unpaid leave and absence. Only final runs include statutory deductions.',
                'payrollMenuMonth' => $period, 'payrollProgress' => $progress,
                'featureView' => 'App\Modules\Payroll\Views\payroll_preparation',
                'preparation' => $presenter->pageData($content, $branches, $filters, $month, $branch, $attendance),
            ]);
        }

        if ($filters['view'] === 'attendance') {
            $attendanceAvailable = $db->tableExists('hr_attendance_month_reviews');
            $selected = $branch === null ? $choices : [$branch => $choices[$branch]];
            $reviews = $attendanceAvailable
                ? (new AttendanceMonthReviewModel($db))->latestForBranches($scope, array_keys($selected), $month->format('Y-m-d')) : [];
            $states = $attendanceAvailable
                ? $this->attendanceStates($companyId, $scope, $selected, $reviews, $month, $permissions) : [];
            $content = $presenter->attendance($selected, $reviews, $states, $month, $attendanceAvailable);
        } else {
            $employees = (new PayrollPreparation(new PayrollPreparationModel($db)))->employees($scope, $branch, $month, $org['currency']);
            $date = $month->format('Y-m-d');
            if ($settings) {
                $policies = new PayrollStatutoryPolicyModel($db);
                $presenter->setPayRules(
                    PayrollApplicability::values((new PayrollApplicabilityModel($db))->defaultsForMonth($scope, $date)),
                    $policies->ready() ? $policies->effective($scope, $date, array_keys($branches)) : [],
                );
            }
            $period = $month->format('Y-m');
            $companyAccess = AdminAccess::organizationAccess((int) auth()->id(), $org)['company'];
            $summary = [];
            if (array_diff(['attendance', 'leave', 'employees', 'payroll_inputs'], $companyAccess) === []) {
                $progress = (new PayrollWorkflow($db))->progress($org, $companyAccess, $period);
                if ($progress['calculation']) {
                    try {
                        $summary = (new PayrollPaySummary($db))->report($scope, "$period-01", $progress, $branch, '');
                    } catch (DomainException | \JsonException) {
                        $summary['runStatus'] = 'Saved totals unavailable. Review the payroll calculation.';
                    }
                }
            }
            if (! $salaries && $db->tableExists('hr_payroll_inputs') && $db->tableExists('hr_payroll_input_events')) {
                $inputs = new PayrollInputModel($db);
                $locked = isset($progress['final'])
                    ? $progress['final']['state'] === 'locked'
                    : (new PayrollFinalRunModel($db))->locked($scope, $date);
                if (! $locked) {
                    $summary['eligible'] = array_fill_keys(array_column($inputs->employeeOptions($scope, (int) auth()->id()), 'id'), true);
                }
                foreach ($inputs->monthEvidence($scope, $date) as $entry) {
                    $summary['adjustments'][$entry['branch_id']][$entry['employee_id']][] = $entry;
                }
            }
            $content = $presenter->employees($employees, $filters, $month, $summary);
            if ($settings && in_array(PayrollStatutoryPolicies::MANAGE, $companyAccess, true)) {
                $content['defaultsUrl'] = site_url("organization/$companyId/payroll/statutory") . '?month=' . $period . '#statutory-defaults';
            }
            if ($salaries) {
                $preparation = $presenter->pageData($content, $choices, $filters, $month, $branch, null);
                return $this->page(compact('org', 'permissions', 'preparation') + [
                    'section' => 'payroll-salaries', 'pageTitle' => 'Employee Salaries',
                    'pageDescription' => 'Select an employee for salary details or expand the amounts below.',
                    'secondaryRecordActions' => [[
                        'label' => 'Loans & Deductions', 'icon' => 'deduction',
                        'href' => site_url("organization/$companyId/payroll/loans") . '?month=' . $period,
                    ]],
                    'featureView' => 'App\Modules\Payroll\Views\payroll_preparation',
                    'payrollMenuMonth' => $month->format('Y-m'),
                    'primaryRecordAction' => [
                        'label' => 'Process Payroll', 'icon' => 'calendar',
                        'href' => site_url("organization/$companyId/payroll/preparation") . '?' . http_build_query([
                            'month' => $month->format('Y-m'), 'branch' => $branch,
                        ]),
                    ],
                ]);
            }
            if ($db->tableExists('hr_payroll_inputs')) {
                $counts = (new PayrollInputModel($db))->counts($scope, $month->format('Y-m-d'), $branch);
                if (array_sum($counts) > 0) {
                    $content['oneTime'] = [
                        'Draft or returned' => (int) ($counts['draft'] ?? 0) + (int) ($counts['returned'] ?? 0),
                        'Awaiting review' => (int) ($counts['pending'] ?? 0),
                        'Approved' => (int) ($counts['approved'] ?? 0),
                    ];
                }
            }
        }

        $inputFilters = ['month' => $month->format('Y-m')];
        if ($branch !== null) {
            $inputFilters['branch_id'] = $branch;
        }
        $adjustments = [
            'label' => 'One-time payroll inputs', 'icon' => 'file',
            'href' => site_url("organization/$companyId/payroll/inputs") . '?' . http_build_query($inputFilters),
        ];
        $drafts = [
            'label' => 'Draft payroll runs', 'icon' => 'file',
            'href' => site_url("organization/$companyId/payroll/drafts") . '?month=' . $month->format('Y-m'),
        ];
        $preparation = $presenter->pageData($content, $choices, $filters, $month, $branch, $attendance);
        if (isset($progress) && ! $progress['draft'] && ! $progress['final'] && $filters['view'] === 'inputs') {
            $preparation['quickStart'] = (new PayrollQuickStart($db))->form($scope, $org, $month);
        }
        $views = array_column($preparation['tabs'], 'href', 'key');
        $steps = [
            ['label' => 'Check employee inputs', 'icon' => 'people', 'href' => $views['inputs'] . '#payroll-preparation-records',
                'detail' => 'Find missing salaries, pending account setup, and deductions.'],
        ];
        if (isset($views['attendance'])) {
            $steps[] = ['label' => 'Check branch attendance', 'icon' => 'calendar', 'href' => $views['attendance'] . '#payroll-preparation-records',
                'detail' => 'Only unresolved exceptions and reopened reviews need attention.'];
        }
        if ($db->tableExists('hr_payroll_inputs')) {
            $steps[] = $adjustments + ['detail' => 'Review one-time earnings, deductions, and recoveries.'];
            $steps[] = [
                'label' => 'Loans & Deductions', 'icon' => 'deduction',
                'href' => site_url("organization/$companyId/payroll/loans") . '?month=' . $month->format('Y-m'),
                'detail' => 'Check salary loans and scheduled recoveries before capturing payroll.',
            ];
        }
        if ($companyAttendance) {
            $steps[] = $drafts + ['detail' => 'Capture the month’s inputs for payroll reconciliation.'];
        }
        $secondary = $companyAttendance ? [$drafts, $adjustments] : [$adjustments];
        if (isset($content['defaultsUrl'])) {
            $secondary[] = ['label' => 'Salary defaults', 'icon' => 'settings', 'href' => $content['defaultsUrl']];
            unset($preparation['defaultsUrl']);
        }
        if (PayrollStatutoryPolicies::supportsCountry($org) && (new PayrollStatutoryPolicyModel($db))->ready()) {
            $secondary[] = [
                'label' => 'Statutory payroll settings', 'icon' => 'settings', 'quiet' => true,
                'href' => site_url("organization/$companyId/payroll/statutory") . '?month=' . $month->format('Y-m'),
            ];
        }
        return $this->page(compact('org', 'permissions') + [
            'section' => 'payroll-preparation', 'pageTitle' => 'Process Payroll',
            'payrollMenuMonth' => $month->format('Y-m'),
            'payrollProgress' => $progress ?? null,
            'pageDescription' => 'Filters change the list only. Payroll runs include all branches.',
            'featureView' => 'App\Modules\Payroll\Views\payroll_preparation',
            'preparation' => $preparation + ['steps' => $steps],
            'primaryRecordAction' => [
                'label' => 'Setup guide', 'href' => '#payroll-setup-guide', 'icon' => 'list', 'editor' => true,
            ],
            'secondaryRecordActions' => $secondary,
        ]);
    }

    private function attendanceBranches(int $companyId, array $branches, array $permissions): array
    {
        if (! in_array('attendance', $permissions, true)) {
            return [null, false];
        }
        try {
            [, , , $authorized] = $this->authorize($companyId, 'attendance');
            return $authorized === null ? [$branches, true] : [array_intersect_key($branches, array_fill_keys($authorized, true)), false];
        } catch (DomainException) {
            return [null, false];
        }
    }

    private function attendanceStates(
        int $companyId, array $scope, array $selected, array $reviews, DateTimeImmutable $month, array $permissions,
    ): array {
        if (! in_array('leave', $permissions, true)) {
            return [];
        }
        try {
            [, , , $leaveBranches] = $this->authorize($companyId, 'leave');
        } catch (DomainException) {
            return [];
        }

        $actor = (int) auth()->id();
        $service = new AttendanceMonthReview(db_connect());
        $now = new DateTimeImmutable();
        $states = [];
        foreach ($selected as $location) {
            $id = (int) $location['id'];
            if ($leaveBranches !== null && ! in_array($id, $leaveBranches, true)) {
                continue;
            }
            $start = AttendanceMonthReview::start($month->format('Y-m'), $location['timezone']);
            $report = $service->report($scope, $id, $start, $actor, true);
            $states[$id] = [
                'state' => AttendanceMonthReview::payrollState($report, $reviews[$id] ?? null, $start, $now),
                'issues' => $report['totals']['issues'], 'empty' => $report['people'] === [],
            ];
        }
        return $states;
    }
}
