<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollStatutoryPolicyModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeZone;
use DomainException;

final class PayrollStatutoryPolicies
{
    public const MANAGE = 'payroll_statutory_manage';
    public const REVIEW = 'payroll_statutory_review';
    public const SCHEMES = [
        'pf' => 'Provident fund (PF)', 'esi' => 'Employees’ State Insurance (ESI)',
        'pt' => 'Professional tax (PT)', 'tds' => 'Income-tax withholding (TDS)',
    ];
    public const COVERAGE = ['configured' => 'Applicable terms', 'not_applicable' => 'Not applicable in this scope'];
    public const STATES = ['pending' => 'Awaiting approval', 'approved' => 'Approved', 'returned' => 'Returned', 'withdrawn' => 'Withdrawn'];
    public const DECISIONS = ['approved' => 'Approve policy', 'returned' => 'Return for changes', 'withdrawn' => 'Withdraw proposal'];

    private PayrollStatutoryPolicyModel $policies;
    private OrganizationReadModel $organizations;

    public function __construct(private BaseConnection $db)
    {
        $this->policies = new PayrollStatutoryPolicyModel($db);
        $this->organizations = new OrganizationReadModel($db);
    }

    public static function supports(array $company): bool
    {
        return $company['country'] === 'IN' && $company['currency'] === 'INR';
    }

    public static function supportsCountry(array $company): bool
    {
        return self::supports($company) || BangladeshPayroll::supports($company);
    }

    public static function schemes(array $company): array
    {
        return BangladeshPayroll::supports($company) ? ['tds' => 'Employment income withholding'] : self::SCHEMES;
    }

    public function propose(array $scope, int $actor, array $input): int
    {
        $key = $this->text($input['request_key'] ?? null);
        if (! preg_match('/\A[0-9a-f]{32}\z/', $key)) {
            throw new DomainException('Open a new form before submitting the policy.');
        }
        $admin = new Administration($this->db);
        return $admin->write(function () use ($scope, $actor, $input, $key, $admin): int {
            [$company, $permissions] = $this->lockScope($scope, $actor, self::MANAGE);
            $choice = PayrollSubmission::choice($input, PayrollSubmission::allowed($scope, $actor, $permissions, self::REVIEW));
            $terms = $this->terms($company, $input);
            $prior = $this->policies->request($scope, $actor, $key);
            if ($prior !== null) {
                if ($choice['state'] === 'approved' && ($prior['state'] !== 'approved'
                    || (int) $prior['decision_by'] !== $actor || $prior['decision_reason'] !== $choice['reason'])) {
                    throw new DomainException('This submission already exists. Open its saved decision.');
                }
                foreach ($terms as $field => $value) {
                    if ((string) $prior[$field] !== (string) $value) {
                        throw new DomainException('This form has been used. Open a new form for a different proposal.');
                    }
                }
                return (int) $prior['id'];
            }
            $this->requireBranch($scope, $terms['branch_id']);
            $record = $scope + $terms + [
                'replaces_id' => $this->policies->approvalAtStart($scope, $terms),
                'preparer_id' => $actor, 'request_key' => $key, 'prepared_at' => Administration::now(), 'state' => 'pending',
            ];
            $id = (int) $this->policies->insert($record);
            $admin->record($actor, 'payroll_statutory.proposed', $id, $scope + ['branch_id' => $terms['branch_id']], null, $this->audit($record));
            if ($choice['state'] === 'approved') {
                $this->decide($scope, $actor, $id, 'approved', $choice['reason']);
            }
            return $id;
        });
    }

    public function decide(array $scope, int $actor, int $id, string $target, string $reason): void
    {
        if (! isset(self::DECISIONS[$target]) || $reason === '' || mb_strlen($reason) > 250) {
            throw new DomainException('Choose a decision and enter a reason of up to 250 characters.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $actor, $id, $target, $reason, $admin): void {
            [$company, $permissions] = $this->lockScope($scope, $actor, $target === 'withdrawn' ? self::MANAGE : self::REVIEW);
            $record = $this->policies->record($scope, $id);
            if ($record !== null && (($record['jurisdiction'] === 'Bangladesh') !== BangladeshPayroll::supports($company))) {
                throw new DomainException('This policy does not match the current payroll country.');
            }
            if ($record === null || ! in_array($target, $this->actions($record, $actor, $permissions), true)) {
                if ($record !== null && $record['state'] === $target
                    && (int) $record['decision_by'] === $actor && $record['decision_reason'] === $reason) {
                    return;
                }
                throw new DomainException('This decision requires a pending proposal and statutory policy access.');
            }
            if ($target === 'approved') {
                $this->requireBranch($scope, $record['branch_id'] === null ? null : (int) $record['branch_id']);
                $replaces = $record['replaces_id'] === null ? null : (int) $record['replaces_id'];
                if ($this->policies->approvalAtStart($scope, $record) !== $replaces) {
                    throw new DomainException('An approved version changed for this start month. Review the current version and submit a new proposal.');
                }
            }
            if (! $this->policies->decide($scope, $id, [
                'state' => $target, 'decision_at' => Administration::now(), 'decision_by' => $actor, 'decision_reason' => $reason,
            ])) {
                throw new DomainException('The proposal changed before this decision was saved.');
            }
            $admin->record($actor, 'payroll_statutory.' . $target, $id, $scope + ['branch_id' => $record['branch_id']],
                $this->audit($record), $this->audit(['state' => $target] + $record) + [
                    'self_approved' => $target === 'approved' && (int) $record['preparer_id'] === $actor,
                ]);
        });
    }

    public function actions(array $record, int $actor, array $permissions): array
    {
        if ($record['state'] !== 'pending') {
            return [];
        }
        if ((int) $record['preparer_id'] === $actor) {
            if (! in_array(self::MANAGE, $permissions, true)) {
                return [];
            }
            $canApprove = in_array(self::REVIEW, $permissions, true)
                && AdminAccess::hasCompanyHrAuthority($actor, $record);
            return $canApprove ? ['approved', 'withdrawn'] : ['withdrawn'];
        }
        return in_array(self::REVIEW, $permissions, true) ? ['approved', 'returned'] : [];
    }

    private function lockScope(array $scope, int $actor, string $permission): array
    {
        // Serialize decisions and replacements with payroll draft capture for the company.
        $this->organizations->lock($scope);
        $company = $this->organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
        $permissions = $company === null ? [] : AdminAccess::organizationAccess($actor, $company)['company'];
        if ($company === null || ! self::supportsCountry($company) || ! $this->policies->ready()
            || array_diff(['employees', 'payroll_inputs', $permission], $permissions) !== []) {
            throw new DomainException('This action requires statutory payroll access and the latest migrations.');
        }
        return [$company, $permissions];
    }

    private function terms(array $company, array $input): array
    {
        $scheme = $this->text($input['scheme'] ?? null);
        $month = PayrollPreparation::month($input['effective_month'] ?? null, new DateTimeZone($company['timezone']));
        $coverage = $this->text($input['coverage'] ?? null);
        $terms = $this->text($input['terms'] ?? null);
        $reference = $this->text($input['source_reference'] ?? null);
        if (! isset(self::schemes($company)[$scheme], self::COVERAGE[$coverage]) || $month === null
            || $terms === '' || mb_strlen($terms) > 4000 || $reference === '' || mb_strlen($reference) > 250) {
            throw new DomainException('Enter the scheme, start month, applicability decision, source reference and reviewed terms.');
        }
        $branch = $input['branch_id'] ?? '';
        $id = RecordQuery::positiveId($branch);
        $jurisdiction = $this->text($input['jurisdiction'] ?? null);
        if ($scheme === 'pt' && ($id === null || $jurisdiction === '' || mb_strlen($jurisdiction) > 80)) {
            throw new DomainException('Professional tax requires a branch and its verified state or union territory.');
        }
        if ($scheme !== 'pt' && ($branch !== '' || $jurisdiction !== '')) {
            throw new DomainException('Use company scope for PF, ESI and income-tax withholding.');
        }
        $employeeRate = $this->decimal($input['employee_rate'] ?? '', 4, 3);
        $employerRate = $this->decimal($input['employer_rate'] ?? '', 4, 3);
        $wageLimit = $this->decimal($input['wage_limit'] ?? '', 2, 8);
        if ($employeeRate > 1000000 || $employerRate > 1000000) {
            throw new DomainException('Contribution percentages must be between 0 and 100.');
        }
        if (($employeeRate !== null || $employerRate !== null || $wageLimit !== null)
            && ($coverage !== 'configured' || ! in_array($scheme, ['pf', 'esi'], true))) {
            throw new DomainException('Use optional rate and wage fields only for applicable PF or ESI terms.');
        }
        $policy = [
            'scheme' => $scheme, 'branch_id' => $id, 'jurisdiction' => $scheme === 'pt' ? $jurisdiction
                : (BangladeshPayroll::supports($company) ? 'Bangladesh' : 'India'),
            'effective_month' => $month->format('Y-m-d'), 'coverage' => $coverage, 'source_reference' => $reference, 'terms' => $terms,
            'employee_rate_units' => $employeeRate, 'employer_rate_units' => $employerRate, 'wage_limit_minor' => $wageLimit,
        ];
        $policy['formula'] = (new PayrollStatutoryFormula())->validate($scheme, $this->text($input['formula'] ?? null), $policy);
        return $policy;
    }

    private function requireBranch(array $scope, ?int $branch): void
    {
        if ($branch !== null && $this->organizations->activeBranch($scope, $branch) === null) {
            throw new DomainException('Select an active branch in this organization.');
        }
    }

    private function decimal(mixed $value, int $places, int $digits): ?int
    {
        if ($value === '') {
            return null;
        }
        if (! is_string($value) || ! preg_match('/\A(\d{1,' . $digits . '})(?:\.(\d{1,' . $places . '}))?\z/', trim($value), $parts)) {
            throw new DomainException('Enter optional rates and wage limits as positive decimal numbers or zero.');
        }
        return (int) $parts[1] * (10 ** $places) + (int) str_pad($parts[2] ?? '', $places, '0');
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function audit(array $record): array
    {
        // Source terms and decision notes belong to the restricted policy record.
        return array_intersect_key($record, array_flip(['state', 'scheme', 'effective_month', 'coverage', 'replaces_id']));
    }
}
