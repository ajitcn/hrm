<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class LoanInstallmentModel extends OrganizationScopedModel
{
    protected $table = 'hr_salary_loan_installments';

    public function forLoan(array $loan): array
    {
        $table = $this->table;
        return $this->inOrganization($loan)->select("$table.*, p.state AS payroll_state, p.month_start AS payroll_month, p.revision AS payroll_revision,
            f.id AS final_run_id, f.settled_at")
            ->join('hr_payroll_inputs p', "p.id = $table.payroll_input_id AND p.tenant_id = $table.tenant_id AND p.company_id = $table.company_id", 'left')
            ->join('hr_payroll_final_runs f', "f.month_start = p.month_start AND f.tenant_id = p.tenant_id AND f.company_id = p.company_id AND f.state = 'locked'"
                . " AND p.state = 'approved'", 'left')
            ->where("$table.loan_id", $loan['id'])->orderBy("$table.due_month")->get()->getResultArray();
    }

    public function installment(array $loan, int $id): ?array
    {
        return $this->inOrganization($loan)->where(['id' => $id, 'loan_id' => $loan['id']])->get()->getRowArray();
    }

    public function linkedInput(array $scope, int $id): ?array
    {
        $table = $this->table;
        return $this->inOrganization($scope)->select("$table.*, l.currency, l.employee_id")
            ->join('hr_salary_loans l', "l.id = $table.loan_id AND l.tenant_id = $table.tenant_id AND l.company_id = $table.company_id")
            ->where("$table.payroll_input_id", $id)->get()->getRowArray();
    }

    public function dueForPayroll(array $scope, string $month, int $actor): array
    {
        $table = $this->table;
        return $this->inOrganization($scope)->select("$table.id, $table.loan_id, l.employee_id")
            ->join('hr_salary_loans l', "l.id = $table.loan_id AND l.tenant_id = $table.tenant_id AND l.company_id = $table.company_id")
            ->join('hr_employees e', 'e.id = l.employee_id AND e.tenant_id = l.tenant_id AND e.company_id = l.company_id')
            ->join('hr_salary_loan_corrections c', 'c.loan_id = l.id AND c.tenant_id = l.tenant_id AND c.company_id = l.company_id AND c.open_slot = 1', 'left')
            ->where(["$table.due_month" => $month, "$table.payroll_input_id" => null])
            ->groupStart()->where('e.user_id', null)->orWhere('e.user_id !=', $actor)->groupEnd()
            ->where('c.id', null)
            ->orderBy('l.employee_id')->orderBy("$table.id")->get(100)->getResultArray();
    }

    public function append(array $installments): void
    {
        $this->db->table($this->table)->insertBatch($installments);
    }

    public function link(array $loan, int $id, int $input): bool
    {
        $this->inOrganization($loan)->where(['id' => $id, 'loan_id' => $loan['id'], 'payroll_input_id' => null])
            ->update(['payroll_input_id' => $input]);
        return $this->db->affectedRows() === 1;
    }
}
