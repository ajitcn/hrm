<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\AttendanceMonthReviewModel;
use App\Modules\Attendance\Services\AttendanceMonthReview;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Payroll\Models\PayrollInputModel;
use App\Modules\Payroll\Models\PayrollPreparationModel;
use App\Modules\Payroll\Models\PayrollStatutoryPolicyModel;
use App\Modules\Payroll\Services\PayrollPreparation;
use App\Modules\Payroll\Services\PayrollPreparationPresenter;
use App\Modules\Payroll\Services\PayrollStatutoryPolicies;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PayrollPreparationController extends PayrollOrganizationController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }

        $path = "organization/$companyId/payroll/preparation";
        $presenter = new PayrollPreparationPresenter($path, $companyId);
        $filters = $presenter->filters($this->request->getGet());
        $db = db_connect();
        $branches = array_column((new OrganizationReadModel($db))->branches($scope), null, 'id');
        [$attendance, $companyAttendance] = $this->attendanceBranches($companyId, $branches, $permissions);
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

        if ($filters['view'] === 'attendance') {
            $attendanceAvailable = $db->tableExists('hr_attendance_month_reviews');
            $selected = $branch === null ? $choices : [$branch => $choices[$branch]];
            $reviews = $attendanceAvailable
                ? (new AttendanceMonthReviewModel($db))->latestForBranches($scope, array_keys($selected), $month->format('Y-m-d')) : [];
            $changed = $this->hasAttendanceChanged($companyId, $scope, $branch, $selected, $reviews, $month, $permissions);
            $content = $presenter->attendance($selected, $reviews, $changed, $month, $attendanceAvailable);
        } else {
            $employees = (new PayrollPreparation(new PayrollPreparationModel($db)))->employees($scope, $branch, $month, $org['currency']);
            $content = $presenter->employees($employees, $filters, $month);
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
        $views = array_column($preparation['tabs'], 'href', 'key');
        $steps = [
            ['label' => 'Check employee inputs', 'icon' => 'people', 'href' => $views['inputs'] . '#payroll-preparation-records',
                'detail' => 'Find missing salaries, pending account setup, and deductions.'],
        ];
        if (isset($views['attendance'])) {
            $steps[] = ['label' => 'Check branch attendance', 'icon' => 'calendar', 'href' => $views['attendance'] . '#payroll-preparation-records',
                'detail' => 'Check month-end reviews and resolve exceptions.'];
        }
        if ($db->tableExists('hr_payroll_inputs')) {
            $steps[] = $adjustments + ['detail' => 'Review one-time earnings, deductions, and recoveries.'];
        }
        if ($companyAttendance) {
            $steps[] = $drafts + ['detail' => 'Capture the month’s inputs for payroll reconciliation.'];
        }
        $secondary = $companyAttendance ? [$adjustments + ['quiet' => true]] : [];
        if (PayrollStatutoryPolicies::supportsCountry($org) && (new PayrollStatutoryPolicyModel($db))->ready()) {
            $secondary[] = [
                'label' => 'Statutory payroll settings', 'icon' => 'settings', 'quiet' => true,
                'href' => site_url("organization/$companyId/payroll/statutory"),
            ];
        }
        return $this->page(compact('org', 'permissions') + [
            'section' => 'payroll-preparation', 'pageTitle' => 'Payroll preparation',
            'payrollMenuMonth' => $month->format('Y-m'),
            'pageDescription' => 'Check the inputs for a calendar month and follow up on missing records.',
            'featureView' => 'App\Modules\Payroll\Views\payroll_preparation',
            'preparation' => $preparation + ['steps' => $steps],
            'primaryRecordAction' => $companyAttendance ? $drafts : $adjustments,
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

    private function hasAttendanceChanged(
        int $companyId, array $scope, ?int $branch, array $selected, array $reviews, DateTimeImmutable $month, array $permissions,
    ): ?bool {
        if ($branch === null || ($reviews[$branch]['state'] ?? null) !== 'reviewed' || ! in_array('leave', $permissions, true)) {
            return null;
        }
        try {
            [, , , $leaveBranches] = $this->authorize($companyId, 'leave');
            if ($leaveBranches !== null && ! in_array($branch, $leaveBranches, true)) {
                return null;
            }
        } catch (DomainException) {
            return null;
        }

        $actor = (int) auth()->id();
        $start = AttendanceMonthReview::start($month->format('Y-m'), $selected[$branch]['timezone']);
        $report = (new AttendanceMonthReview(db_connect()))->report($scope, $branch, $start, $actor, true);
        return ! hash_equals($reviews[$branch]['source_hash'], $report['hash']);
    }
}
