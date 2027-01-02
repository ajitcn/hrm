<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Services\PayrollPayslipPresenter;
use App\Modules\Payroll\Services\PayrollRunSnapshot;
use DomainException;

final class GeneratedPayslipController extends PayrollOrganizationController
{
    public function archive(int $companyId, int $id)
    {
        try {
            [, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        if (! in_array(\App\Modules\Payroll\Services\PayrollFinalRuns::SETTLE, $permissions, true)) {
            return $this->denied();
        }
        try {
            $archive = (new \App\Modules\Payroll\Services\PublishedPayslips(db_connect()))->archive($scope, $id, (int) auth()->id());
        } catch (DomainException $error) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody($error->getMessage());
        }
        return $this->response->download("payslips-run-$id.zip", $archive, true)
            ->setHeader('Cache-Control', 'private, no-store')->setHeader('X-Content-Type-Options', 'nosniff');
    }

    public function organization(int $companyId, int $id, int $employee)
    {
        try {
            [, $scope] = $this->payrollAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $self = (new EmployeeModel())->idForAccount($scope, (int) auth()->id()) === $employee;
        $publishedOnly = true;
        if (! $self) {
            try {
                $this->payrollAttendanceAccess($companyId);
                $publishedOnly = false;
            } catch (DomainException) {
                // Payroll readers can open published payslips with the same scope as imported PDFs.
            }
        }
        return $this->payslip($scope, $id, $employee, $publishedOnly);
    }

    public function mine(int $id)
    {
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id());
        if ($employee === null) {
            return $this->denied();
        }
        return $this->payslip(['tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id']], $id, (int) $employee['id'], true);
    }

    private function payslip(array $scope, int $id, int $employee, bool $publishedOnly)
    {
        $db = db_connect();
        $runs = new PayrollFinalRunModel($db);
        $run = $runs->ready() ? $runs->record($scope, $id) : null;
        if ($run === null || $run['state'] !== 'locked' || ($publishedOnly && $run['published_at'] === null)
            || ! (new PayrollFinalEmployeeModel($db))->contains($scope, $id, $employee)) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Generated payslip unavailable.');
        }
        try {
            $snapshot = (new PayrollRunSnapshot($db))->read($run);
        } catch (DomainException $error) {
            return $this->response->setStatusCode(409)->setHeader('Cache-Control', 'no-store')->setBody($error->getMessage());
        }
        if (! isset($snapshot['people'][$employee])) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Generated payslip unavailable.');
        }
        $person = $snapshot['people'][$employee];
        $slip = (new PayrollPayslipPresenter())->fromRun($run, $snapshot, $employee);
        (new Administration($db))->record((int) auth()->id(), 'payroll_run.payslip_viewed', $id,
            $scope + ['branch_id' => $person['branchId']], null, ['employee_id' => $employee]);
        return $this->response->setHeader('Cache-Control', 'private, no-store')->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody(view('App\Modules\Payroll\Views\generated_payslip', compact('slip')));
    }
}
