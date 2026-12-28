<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Payroll\Services\BangladeshPayroll;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Payroll\Services\PayrollFinalRuns;
use DateTimeImmutable;
use DomainException;

final class BangladeshPayrollExportController extends PayrollOrganizationController
{
    public function download(int $company, int $draft, int $calculation)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($company);
        } catch (DomainException) {
            return $this->denied();
        }
        if (! in_array(PayrollFinalRuns::SETTLE, $permissions, true) || ! BangladeshPayroll::supports($org)
            || ! db_connect()->tableExists('hr_payroll_bd_workpapers')) {
            return $this->denied();
        }
        try {
            $register = (new BangladeshPayroll(db_connect()))->reconciliationRegister($scope, $draft, $calculation, (int) auth()->id(), new DateTimeImmutable());
        } catch (DomainException $error) {
            return $this->response->setStatusCode(409)->setHeader('Cache-Control', 'no-store')->setBody($error->getMessage());
        }

        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, [
            'Payroll month', 'Employee number', 'Employee', 'Branch', 'Currency', 'Draft balance',
            'Taxable pay', 'Income tax withholding', 'Projected balance', 'Policy version', 'Calculation reference', 'Workpaper revision',
        ], ',', '"', '');
        foreach ($register['rows'] as $item) {
            $person = $item['employee'];
            $entry = $item['workpaper'];
            $amounts = array_map(EmployeePayrollProfilePresenter::decimal(...), [
                $person['totals']['beforeStatutory'], (int) $entry['taxable_minor'], (int) $entry['withholding_minor'], (int) $entry['projected_net_minor'],
            ]);
            fputcsv($stream, [
                $register['month'], $this->safe($person['number'] ?? ''), $this->safe($person['name']), $this->safe($person['branch']),
                'BDT', ...$amounts, $entry['policy_reference'], $entry['evidence_reference'], $entry['revision'],
            ], ',', '"', '');
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        return $this->response->download("bangladesh-payroll-review-$calculation.csv", $csv)->setHeader('Cache-Control', 'private, no-store');
    }

    private function safe(string $value): string
    {
        return preg_match('/\A[\s\x00-\x1f]*[=+\-@]|\A[\t\r\n]/u', $value) ? "'" . $value : $value;
    }
}
