<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Payroll\Models\LoanInstallmentModel;
use App\Modules\Payroll\Models\LoanCorrectionModel;
use App\Modules\Payroll\Models\PayrollInputModel;
use App\Modules\Payroll\Models\SalaryLoanModel;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Payroll\Services\PayrollPreparation;
use App\Modules\Payroll\Services\PayrollInputs;
use App\Modules\Payroll\Services\LoanCorrections;
use App\Modules\Payroll\Services\SalaryLoans;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeZone;
use DomainException;

final class SalaryLoanController extends PayrollOrganizationController
{
    public function index(int $company)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAccess($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$company/payroll/loans";
        $month = PayrollPreparation::month($this->request->getGet('month'), new DateTimeZone($org['timezone']))?->format('Y-m') ?? '';
        $monthQuery = $month === '' ? [] : ['month' => $month];
        $employeeId = RecordQuery::positiveId($this->request->getGet('employee'));
        $actor = (int) auth()->id();
        $options = (new PayrollInputModel())->employeeOptions($scope, $actor);
        $selectedEmployee = null;
        if ($this->request->getGet('employee') !== null) {
            $selectedEmployee = array_column($options, null, 'id')[$employeeId] ?? null;
            if ($selectedEmployee === null) {
                return $this->denied();
            }
            $monthQuery['employee'] = (string) $employeeId;
        }
        $returnQuery = $monthQuery === [] ? '' : '?' . http_build_query($monthQuery);
        $q = RecordQuery::search($this->request->getGet('q'));
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $query = (new SalaryLoanModel())->directory($scope)
            ->groupStart()->where('e.user_id !=', $actor)->orWhere('e.user_id', null)->groupEnd();
        if ($selectedEmployee !== null) {
            $query->where('e.id', $employeeId);
        }
        if ($q !== '') {
            $query->groupStart()->like('e.name', $q)->orLike('hr_salary_loans.reference', $q)->groupEnd();
        }
        $total = $query->countAllResults(false);
        $records = $query->orderBy('hr_salary_loans.id', 'DESC')->get(25, ($page - 1) * 25)->getResultArray();
        $employees = array_values(array_filter($selectedEmployee ? [$selectedEmployee] : $options,
            static fn (array $employee): bool => (bool) $employee['active']));
        $rows = array_map(static fn (array $loan): array => [
            'name' => $loan['employee_name'], 'cells' => [
                $loan['reference'], $loan['branch_name'], ['date' => $loan['disbursed_on']],
                EmployeePayrollProfilePresenter::money((int) $loan['recoverable_minor'], $loan['currency']),
            ],
            'actions' => [['label' => 'View schedule', 'href' => site_url("$path/{$loan['id']}") . $returnQuery, 'quiet' => true]],
        ], $records);
        $draftRecoveries = ['label' => 'Draft monthly recoveries', 'href' => '#loan-month', 'editor' => true, 'icon' => 'audit', 'quiet' => true];
        return $this->page(compact('org', 'permissions', 'path', 'employees') + [
            'section' => 'salary-loans', 'pageTitle' => 'Loans & Deductions', 'featureView' => 'App\Modules\Payroll\Views\salary_loan_directory',
            'employeeName' => $selectedEmployee['name'] ?? '',
            'salaryDirectory' => site_url($selectedEmployee ? "organization/$company/employees/$employeeId/payroll"
                : "organization/$company/payroll/salaries") . ($month === '' ? '' : '?month=' . $month),
            'inputDirectory' => site_url("organization/$company/payroll/inputs") . ($month === '' ? '' : '?month=' . $month),
            'allLoans' => site_url($path) . ($month === '' ? '' : '?month=' . $month),
            'payrollMenuMonth' => $month,
            'selectedMonth' => $month,
            'currency' => $org['currency'],
            'collection' => ['key' => 'salary-loans', 'heading' => 'Approved loan agreements', 'nameColumn' => 'Employee',
                'columns' => ['Agreement reference', 'Branch', 'Disbursed', 'Total to recover'], 'rows' => $rows,
                'meta' => RecordQuery::countLabel(count($rows), $total, 'agreement', 'agreements'), 'empty' => 'No loan agreements match this view.'],
            'search' => ['path' => $path, 'label' => 'Employee or agreement reference', 'q' => $q,
                'resetUrl' => site_url($path) . $returnQuery, 'activeCount' => (int) ($q !== ''), 'hidden' => $monthQuery],
            'pager' => ['page' => $page, 'more' => $page * 25 < $total, 'filters' => $monthQuery + ['q' => $q]],
            'canCreateLoan' => $employees !== [],
            'primaryRecordAction' => $employees === [] ? ($selectedEmployee ? null : $draftRecoveries)
                : ['label' => 'Record salary loan', 'href' => '#loan-new', 'editor' => true, 'icon' => 'plus'],
            'secondaryRecordActions' => $employees === [] || $selectedEmployee ? [] : [$draftRecoveries],
        ]);
    }

    public function detail(int $company, int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAccess($company);
            $loan = $this->accessibleLoan($scope, $id);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$company/payroll/loans/$id";
        $back = "organization/$company/payroll/loans";
        $money = static fn ($amount): string => EmployeePayrollProfilePresenter::money((int) $amount, $loan['currency']);
        $corrections = new LoanCorrectionModel();
        $history = $corrections->history($scope, $id);
        $active = $corrections->active($scope, $id);
        $predecessor = $corrections->successorOf($scope, $id);
        $facts = [
            'Reference' => $loan['reference'], 'Employee' => $loan['employee_name'], 'Recorded branch' => $loan['branch_name'],
            'Disbursed' => display_date($loan['disbursed_on']), 'Principal already disbursed' => $money($loan['principal_minor']),
            'Total approved recovery' => $money($loan['recoverable_minor']), 'Regular installment' => $money($loan['regular_minor']),
            'Terms note' => $loan['reason'],
        ];
        if ($predecessor !== null) {
            unset($facts['Disbursed'], $facts['Principal already disbursed']);
            $facts['Schedule'] = 'Continued from an approved correction';
        }
        $rows = [];
        $editors = [];
        $reconciled = 0;
        foreach ((new LoanInstallmentModel())->forLoan($loan) as $line) {
            $item = (int) $line['id'];
            $due = substr($line['due_month'], 0, 7);
            $amount = $money($line['amount_minor']);
            $state = $line['settled_at'] !== null ? 'Payroll reconciled' : (PayrollInputs::STATES[$line['payroll_state']] ?? 'Scheduled');
            $row = ['name' => substr($due, 5, 2) . '-' . substr($due, 0, 4), 'cells' => [$amount, ['badge' => $state, 'tone' => match (true) {
                $line['settled_at'] !== null || $line['payroll_state'] === 'approved' => 'success',
                in_array($line['payroll_state'], ['pending', 'returned'], true) => 'warning',
                default => 'neutral',
            }]]];
            if ($line['payroll_input_id'] === null && $active === null) {
                $row['actions'] = [['label' => 'Draft recovery', 'href' => "#loan-installment-$item", 'editor' => true, 'quiet' => true]];
                $editors[] = compact('item', 'due', 'amount');
            } elseif ($line['payroll_input_id'] !== null) {
                $row['actions'] = [['label' => 'View payroll input', 'href' => site_url("organization/$company/payroll/inputs/{$line['payroll_input_id']}"), 'quiet' => true]];
            }
            if ($line['settled_at'] !== null) {
                $reconciled += (int) $line['amount_minor'];
            }
            $rows[] = $row;
        }
        if (($active['state'] ?? null) === 'approved') {
            $facts['Balance addressed by correction'] = $money($active['outstanding_minor']);
            $facts['Remaining on this schedule'] = $money(0);
        } else {
            $facts['Remaining after reconciled payroll'] = $money((int) $loan['recoverable_minor'] - $reconciled);
        }
        $workflow = new LoanCorrections(db_connect());
        $available = false;
        $blocked = null;
        if ($active === null) {
            try {
                [$balance] = $workflow->evidence($loan);
                $available = true;
            } catch (DomainException $error) {
                $blocked = $error->getMessage();
            }
        }
        $actor = (int) auth()->id();
        $review = ($active['state'] ?? null) === 'pending' && (int) $active['prepared_by'] !== $actor
            && in_array('payroll_input_review', $permissions, true);
        $withdraw = ($active['state'] ?? null) === 'pending' && (int) $active['prepared_by'] === $actor;
        $changes = [
            'canPropose' => $available, 'canReview' => $review, 'canWithdraw' => $withdraw, 'blocked' => $blocked,
            'actions' => LoanCorrections::ACTIONS, 'balance' => $available ? $money($balance) : '',
            'reviewBalance' => $active === null ? null : $money($active['outstanding_minor']),
            'requestKey' => bin2hex(random_bytes(16)), 'current' => $active,
            'sourceUrl' => $predecessor === null ? null : site_url("$back/{$predecessor['loan_id']}"),
            'successorUrl' => empty($active['successor_loan_id']) ? null : site_url("$back/{$active['successor_loan_id']}"),
            'history' => $history,
        ];
        $collection = ['key' => 'salary-loan-schedule', 'heading' => 'Recovery schedule', 'nameColumn' => 'Scheduled month',
            'columns' => ['Installment', 'Payroll status'], 'empty' => 'There are no scheduled installments.', 'rows' => $rows, 'meta' => count($rows) . ' installments'];
        $month = PayrollPreparation::month($this->request->getGet('month'), new DateTimeZone($org['timezone']));
        $filters = $month ? ['month' => $month->format('Y-m')] : [];
        if (RecordQuery::positiveId($this->request->getGet('employee')) === (int) $loan['employee_id']) {
            $filters['employee'] = (int) $loan['employee_id'];
        }
        $backUrl = site_url($back) . ($filters ? '?' . http_build_query($filters) : '');
        return $this->page(compact('org', 'permissions', 'path', 'backUrl', 'facts', 'editors', 'collection', 'changes') + [
            'section' => 'salary-loans', 'pageTitle' => 'Salary loan · ' . $loan['reference'], 'featureView' => 'App\Modules\Payroll\Views\salary_loan_detail',
        ]);
    }

    public function create(int $company)
    {
        try {
            [$org, $scope] = $this->payrollAccess($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $back = site_url("organization/$company/payroll/loans");
        try {
            $loan = (new SalaryLoans(db_connect()))->record($scope, $org, (int) auth()->id(), $this->request->getPost());
            return redirect()->to("$back/$loan")->with('admin_notice', 'Approved loan and recovery schedule recorded.');
        } catch (DomainException $error) {
            return redirect()->to($back . '#loan-new')->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            return $this->payrollWriteError($back, $error);
        }
    }

    public function draft(int $company, int $id, int $installment)
    {
        try {
            [, $scope] = $this->payrollAccess($company);
            $this->accessibleLoan($scope, $id);
        } catch (DomainException) {
            return $this->denied();
        }
        $back = site_url("organization/$company/payroll/loans/$id");
        try {
            $input = (new SalaryLoans(db_connect()))->draft($scope, $id, $installment, (int) auth()->id(), $this->request->getPost('month'));
            return redirect()->to(site_url("organization/$company/payroll/inputs/$input"))->with('admin_notice', 'Loan recovery drafted for payroll review.');
        } catch (DomainException $error) {
            return redirect()->to($back)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            return $this->payrollWriteError($back, $error);
        }
    }

    public function draftMonth(int $company)
    {
        try {
            [$org, $scope] = $this->payrollAccess($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $back = site_url("organization/$company/payroll/loans");
        try {
            $month = $this->request->getPost('month');
            $drafted = (new SalaryLoans(db_connect()))->draftMonth($scope, $org, (int) auth()->id(), $month);
            if ($drafted === 0) {
                return redirect()->to($back)->with('admin_notice', 'No undrafted installments are scheduled for that month.');
            }
            $location = site_url("organization/$company/payroll/inputs") . '?' . http_build_query(['month' => $month, 'category' => 'loan_recovery']);
            return redirect()->to($location)->with('admin_notice', "$drafted loan recovery drafts are ready for payroll review.");
        } catch (DomainException $error) {
            return redirect()->to($back . '#loan-month')->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            return $this->payrollWriteError($back, $error);
        }
    }

    private function accessibleLoan(array $scope, int $id): array
    {
        $loan = (new SalaryLoanModel())->record($scope, $id);
        if ($loan === null || (int) $loan['employee_user_id'] === (int) auth()->id()) {
            throw new DomainException('Loan unavailable.');
        }
        return $loan;
    }
}
