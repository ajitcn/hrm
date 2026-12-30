<?php

namespace App\Modules\Performance\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Access\Services\ModuleActionAccess;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Employees\Services\EmployeeSalary;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\EmployeePayrollProfileModel;
use App\Modules\Payroll\Models\EmployeePayslipModel;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Payroll\Services\EmployeePayrollProfiles;
use App\Modules\Performance\Models\PerformanceReviewModel;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class AnnualPerformance
{
    private Administration $admin;
    private PerformanceReviewModel $reviews;
    private EmployeeSalaryModel $salaries;
    private EmployeePayrollProfileModel $profiles;

    public function __construct(private BaseConnection $db)
    {
        $this->admin = new Administration($db);
        $this->reviews = new PerformanceReviewModel($db);
        $this->salaries = new EmployeeSalaryModel($db);
        $this->profiles = new EmployeePayrollProfileModel($db);
    }

    public function submit(array $scope, int $employee, int $actor, array $input): void
    {
        $scores = PerformanceRating::scores($input);
        $total = array_sum($scores);
        $recommended = PerformanceRating::recommended($total);
        $override = $input['override_percentage'] ?? '';
        $proposed = $override === '' ? $recommended : PerformanceRating::percentage($override);
        $overrideNote = $proposed === $recommended ? null : WorkInput::text(
            $input['override_note'] ?? null, 3, 250, 'Give a reason for changing the recommended percentage.',
        );
        $note = WorkInput::text($input['rating_note'] ?? null, 3, 250, 'Enter a note explaining this rating.');
        $year = WorkInput::id($input['review_year'] ?? null, 'Choose a valid review year.');
        $previous = ($input['previous_id'] ?? '') === '' ? null : WorkInput::id($input['previous_id'], 'Reload the review before editing.');
        $reviewerInput = $input['assigned_reviewer_id'] ?? '';
        $reviewer = $reviewerInput === '' ? null : WorkInput::id($reviewerInput, 'Choose an authorized reviewer.');
        $version = $input['review_version'] ?? '';
        $key = $input['request_key'] ?? null;
        if (! is_string($key) || preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1) {
            throw new DomainException('Open a fresh rating form.');
        }

        $this->admin->write(function () use ($scope, $employee, $actor, $input, $scores, $total, $recommended, $proposed, $overrideNote, $note, $year, $previous, $version, $key, $reviewer): void {
            [$org, $person, $permissions, $today] = $this->lock($scope, $employee, $actor, 'create');
            if ($overrideNote !== null && ! in_array('payroll_inputs', $permissions, true)) {
                throw new DomainException('Payroll input access is required to override the recommended increment.');
            }
            $month = EmployeeSalary::details($org['currency'], ['salary_month' => $input['effective_month'] ?? '', 'monthly_salary' => '1'])['effective_month'];
            $terms = [
                'employee_id' => $employee, 'review_year' => $year, 'effective_month' => $month,
                'scores' => json_encode($scores, JSON_THROW_ON_ERROR), 'proposed_bps' => $proposed,
                'rating_note' => $note, 'override_note' => $overrideNote,
            ];
            if ($this->reviews->reviewerSelectionAvailable()) {
                $terms['assigned_reviewer_id'] = $reviewer;
            } elseif ($reviewer !== null) {
                throw new DomainException('Apply the performance reviewer migration before assigning a reviewer.');
            }
            $prior = $this->reviews->request($scope, $actor, $key);
            if ($prior !== null) {
                $target = $version === '' ? $prior['previous_id'] : $prior['id'];
                if ($previous === ($target === null ? null : (int) $target) && $terms == array_intersect_key($prior, $terms)) {
                    return;
                }
                throw new DomainException('Open a new form before submitting different review details.');
            }
            if ($year < 2000 || $year > (int) $today->format('Y') || (int) substr($month, 0, 4) < $year
                || $month < $today->format('Y-m-01')) {
                throw new DomainException('Choose a current or past review year and an effective month in the current month or later.');
            }
            $latest = $this->reviews->latest($scope, $employee, $year);
            $editingPending = $latest !== null && PerformanceRating::canEditPending($latest, $actor);
            if ($previous !== ($latest === null ? null : (int) $latest['id'])
                || ($version === '' && $latest !== null && $latest['state'] !== 'returned')
                || ($version !== '' && (! $editingPending || $version !== $latest['request_key']))) {
                throw new DomainException('This rating cannot be changed from this form. Open the latest review to see the available actions.');
            }
            if ($reviewer !== null && ! (new PerformanceReviewers($this->db))->canAssign($org, $reviewer, (int) $person['user_id'], (int) $person['branch_id'])) {
                throw new DomainException('Choose an authorized reviewer from this organization who is eligible for this employee.');
            }
            [$base, $profile] = $this->base($person, $org['currency'], $month);
            $minor = $base === null ? null : (int) $base['monthly_minor'];
            $values = $terms + PerformanceRating::amounts($minor, $proposed) + [
                'total_marks' => $total, 'recommended_bps' => $recommended,
                'currency' => $org['currency'], 'base_salary_id' => $base['id'] ?? null, 'base_profile_id' => $profile['id'] ?? null,
                'base_minor' => $minor, 'request_key' => $key,
            ];
            if ($editingPending) {
                // Rotating the request key invalidates any edit or approval form opened for the prior values.
                if (! $this->reviews->updatePending($latest, $values)) {
                    throw new DomainException('This review has already changed. Reload it before editing.');
                }
                $this->admin->record($actor, 'performance_review.edited', (int) $latest['id'], $scope, null, [
                    'employee_id' => $employee, 'review_year' => $year, 'state' => 'pending', 'assigned_reviewer_id' => $reviewer,
                ]);
                return;
            }
            $id = $this->reviews->add($scope + $values + [
                'active_slot' => 1, 'state' => 'pending', 'previous_id' => $previous,
                'submitted_by' => $actor, 'submitted_at' => Administration::now(),
            ]);
            $this->audit($scope, $actor, $id, $employee, $year, 'submitted', $previous, $reviewer);
        });
    }

    public function decide(array $scope, int $employee, int $id, int $actor, array $input): void
    {
        $decision = $input['decision'] ?? '';
        if (! in_array($decision, ['approve', 'return', 'reject'], true)) {
            throw new DomainException('Choose whether to approve, return, or reject this review.');
        }
        $note = WorkInput::text($input['decision_note'] ?? null, 3, 250, 'Enter a reason for the decision.');
        $this->admin->write(function () use ($scope, $employee, $id, $actor, $input, $decision, $note): void {
            [$org, $person, , $today] = $this->lock($scope, $employee, $actor, 'approve');
            $review = $this->reviews->pending($scope, $employee, $id) ?? throw new DomainException('This review is no longer awaiting approval.');
            $isSubmitter = (int) $review['submitted_by'] === $actor;
            if (! PerformanceRating::canDecidePending($review, $actor)) {
                throw new DomainException(($review['assigned_reviewer_id'] ?? null) !== null
                    ? 'Only the assigned reviewer can decide this rating.'
                    : 'Choose your own account in Approval by before deciding a rating you submitted.');
            }
            if ($isSubmitter && $decision === 'return') {
                throw new DomainException('Use Edit rating to change a rating you submitted.');
            }
            if (($input['review_version'] ?? null) !== $review['request_key']) {
                throw new DomainException('This rating has changed. Reload it before recording a decision.');
            }
            $changes = ['decided_by' => $actor, 'decided_at' => Administration::now(), 'decision_note' => $note];
            $changes += match ($decision) {
                'return' => ['state' => 'returned', 'active_slot' => null],
                // Rejection closes the annual review and retains the proposal for history.
                'reject' => ['state' => 'rejected'],
                'approve' => $this->approve($org, $person, $review, $actor, $today, $input),
            };
            if (! $this->reviews->updatePending($review, $changes)) {
                throw new DomainException('This review has already changed.');
            }
            $this->audit($scope, $actor, $id, $employee, (int) $review['review_year'], $changes['state'],
                selfApproved: $isSubmitter && $decision === 'approve');
        });
    }

    private function approve(array $org, array $person, array $review, int $actor, DateTimeImmutable $today, array $input): array
    {
        $month = $review['effective_month'];
        if (! $person['active'] || $month < $today->format('Y-m-01') || $review['currency'] !== $org['currency']) {
            throw new DomainException('Return this review and resubmit it with the current currency and an open effective month.');
        }
        [$base, $profile] = $this->base($person, $org['currency'], $month);
        if ((int) ($base['id'] ?? 0) !== (int) $review['base_salary_id']
            || (int) ($base['monthly_minor'] ?? 0) !== (int) $review['base_minor']
            || (int) ($profile['id'] ?? 0) !== (int) $review['base_profile_id']) {
            throw new DomainException('The salary or its structure changed. Return this review for a fresh proposal.');
        }
        $override = $input['final_percentage'] ?? '';
        $bps = $override === '' ? (int) $review['proposed_bps'] : PerformanceRating::percentage($override);
        if ($bps > 0 && $base === null) {
            throw new DomainException('Record a salary before approving a positive increment, then resubmit this review.');
        }
        $amounts = PerformanceRating::amounts($base === null ? null : (int) $base['monthly_minor'], $bps);
        $salaryId = $amounts['increment_minor'] > 0
            ? $this->recordSalary($person, $profile, $review, $actor, $amounts['revised_minor'], $input)
            : null;
        return ['state' => 'approved', 'final_bps' => $bps, 'salary_id' => $salaryId] + $amounts;
    }

    private function recordSalary(array $person, ?array $profile, array $review, int $actor, int $revised, array $input): int
    {
        $month = $review['effective_month'];
        if ($revised > PerformanceRating::MAX_SALARY) {
            throw new DomainException('The revised salary exceeds the supported payroll amount.');
        }
        if (($this->salaries->latestMonth($person) ?? '') >= $month
            || ($this->profiles->latest($person)['effective_month'] ?? '') >= $month) {
            throw new DomainException('A salary or payroll profile is already scheduled for this month or later. Return this review to choose a later month.');
        }
        $filed = (new EmployeePayslipModel($this->db))->lastFiledMonth($person);
        if ($filed !== null && $month <= $filed) {
            throw new DomainException('Choose an effective month after the latest payslip under review or published.');
        }
        $components = $profile === null ? [] : EmployeePayrollProfiles::fixedComponents($input, $revised);
        $ctc = $profile === null || ($input['annual_ctc'] ?? '') === '' ? null : EmployeePayrollProfiles::minor($input['annual_ctc']);
        $context = $person + ['employee_id' => $person['id']];
        (new EmployeeSalary($this->db))->insertVersion($this->admin, $actor, $context, [
            'effective_month' => $month, 'monthly_minor' => $revised, 'currency' => $review['currency'],
        ]);
        $salaryId = (int) $this->salaries->findForMonth($context, $month)['id'];
        if ($profile !== null) {
            $this->profiles->add($person, [
                'salary_id' => $salaryId, 'effective_month' => $month, 'components' => json_encode($components, JSON_THROW_ON_ERROR),
                'annual_ctc_minor' => $ctc, 'applicability' => $profile['applicability'], 'created_at' => Administration::now(),
            ]);
        }
        return $salaryId;
    }

    private function base(array $person, string $currency, string $month): array
    {
        $before = (new DateTimeImmutable($month))->modify('-1 day')->format('Y-m-d');
        $salary = $this->salaries->effectiveForEmployee($person + ['employee_id' => $person['id']], $before, $currency);
        $profile = $salary === null ? null : $this->profiles->forSalary($person, (int) $salary['id']);
        if ($profile !== null) {
            $changes = (new \App\Modules\Payroll\Models\PayrollApplicabilityModel($this->db))
                ->effective($person, [$profile['id']], $before);
            $profile['applicability'] = $changes[$person['id']][$profile['id']]['applicability'] ?? $profile['applicability'];
        }
        return [$salary, $profile];
    }

    private function lock(array $scope, int $employee, int $actor, string $action): array
    {
        $orgs = new OrganizationReadModel($this->db);
        // Match payroll's company-then-employee lock order before reading salary versions.
        $orgs->lock($scope);
        $org = $orgs->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
        $employees = new EmployeeModel($this->db);
        $employees->lockForChange($scope, $employee);
        $person = $employees->requireInOrganization($scope, $employee, $action === 'create');
        $permissions = $org === null ? [] : AdminAccess::permissionsForBranch(AdminAccess::organizationAccess($actor, $org), (int) $person['branch_id']);
        if (! AdminAccess::canViewEmployees($permissions) || ! ModuleActionAccess::allows($permissions, 'performance', $action, false)
            || ($action === 'approve' && ! in_array('payroll_inputs', $permissions, true))) {
            throw new DomainException('You do not have permission for this performance review action.');
        }
        if ((int) $person['user_id'] === $actor) {
            throw new DomainException('Choose a different employee for this review.');
        }
        return [$org, $person, $permissions, new DateTimeImmutable('today', new DateTimeZone($org['timezone']))];
    }

    private function audit(array $scope, int $actor, int $id, int $employee, int $year, string $state, ?int $previous = null, ?int $reviewer = null, bool $selfApproved = false): void
    {
        $this->admin->record($actor, 'performance_review.' . $state, $id, $scope, null, [
            'employee_id' => $employee, 'review_year' => $year, 'state' => $state,
        ] + ($previous === null ? [] : ['previous_review_id' => $previous])
            + ($reviewer === null ? [] : ['assigned_reviewer_id' => $reviewer])
            + ($selfApproved ? ['self_approved' => true] : []));
    }
}
