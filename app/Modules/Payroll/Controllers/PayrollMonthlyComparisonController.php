<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Payroll\Services\PayrollMonthlyComparison;
use App\Modules\Payroll\Services\PayrollMonthlyComparisonPresenter;
use DomainException;
use JsonException;

final class PayrollMonthlyComparisonController extends PayrollOrganizationController
{
    public function index(int $company, int $run)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($company);
        } catch (DomainException) {
            return $this->denied();
        }
        try {
            $data = (new PayrollMonthlyComparison(db_connect()))->forRun($scope, $run);
        } catch (DomainException | JsonException) {
            return $this->response->setStatusCode(409)->setHeader('Cache-Control', 'private, no-store')
                ->setBody('The saved payroll snapshots could not be verified.');
        }
        if ($data === null) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'private, no-store')->setBody('Payroll comparison unavailable.');
        }
        $comparison = (new PayrollMonthlyComparisonPresenter())->page($data, "organization/$company/payroll/final", $this->request->getGet());
        return $this->page(compact('org', 'permissions', 'comparison') + [
            'section' => 'payroll-final', 'pageTitle' => 'Month-over-month payroll comparison',
            'payrollMenuMonth' => substr($data['current']['month'], 0, 7),
            'featureView' => 'App\Modules\Payroll\Views\payroll_monthly_comparison',
        ]);
    }
}
