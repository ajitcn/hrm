<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Payroll\Services\PayrollPreparation;
use App\Modules\Payroll\Services\PayrollWorkflow;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeZone;
use DomainException;

abstract class PayrollOrganizationController extends OrganizationController
{
    protected function page(array $data)
    {
        $stage = match ($data['section'] ?? '') {
            'payroll-preparation' => match ($data['preparation']['period']['view']) {
                'attendance' => 'attendance', 'summary' => 'summary', default => 'salaries',
            },
            'payroll-inputs' => 'inputs',
            'payroll-drafts' => 'draft',
            'payroll-attendance' => 'reconcile',
            'payroll-calculation' => 'calculate',
            'payroll-statutory-reconciliation', 'payroll-bangladesh' => 'statutory',
            default => $data['processStage'] ?? null,
        };
        if ($stage !== null) {
            $data['navigationKey'] = 'payroll-preparation';
        }
        $current = $data['navigationKey'] ?? $data['section'] ?? '';
        $current = match ($current) {
            'salary-loans' => 'payroll-salaries',
            'payroll-statutory' => 'payroll-settings',
            default => $current,
        };
        $data['navigationKey'] = $current;
        if (isset($data['org'])) {
            $org = $data['org'];
            $month = PayrollPreparation::month(
                $data['payrollMenuMonth'] ?? $this->request->getGet('month'), new DateTimeZone($org['timezone']),
            );
            $data['payrollMenuMonth'] = $month?->format('Y-m');
            if ($stage !== null && $month !== null) {
                $permissions = AdminAccess::organizationAccess((int) auth()->id(), $org)['company'];
                if (array_diff(['employees', 'payroll_inputs'], $permissions) === []) {
                    $branch = $data['preparation']['period']['branch'] ?? $data['processBranch'] ?? null;
                    $service = new PayrollWorkflow(db_connect());
                    $progress = $data['payrollProgress'] ?? $service->progress($org, $permissions, $data['payrollMenuMonth']);
                    if ($stage === 'statutory' && ($data['workspace']['readyForFinal'] ?? null) === false) {
                        // Keep an existing final run accessible, but do not offer a new submission yet.
                        $progress['canFinalize'] = false;
                    }
                    $workflow = $service->guide($org, $progress, $data['payrollMenuMonth'], $stage, $branch ?: null);
                    $data['workflow'] = $workflow + ['stageView' => $data['featureView'], 'stageData' => $data];
                    $data['featureView'] = 'App\Modules\Payroll\Views\process_payroll';
                }
            }
        }

        return parent::page($data + ['workspaceClass' => 'payroll-workspace']);
    }

    protected function payrollWriteError(string $path, DatabaseException $error)
    {
        log_message('error', 'Payroll write failed with database code {code}.', ['code' => $error->getCode()]);
        return redirect()->to($path)->with('admin_error', 'The payroll change could not be saved. Check the current record before retrying.');
    }

    protected function payrollAccess(int $companyId): array
    {
        [$org, $scope, $permissions, $branches] = $this->authorize($companyId, 'payroll_inputs');
        if ($branches !== null || ! in_array('employees', $permissions, true)) {
            throw new DomainException('Organization-wide payroll and employee access is required.');
        }
        return [$org, $scope, $permissions];
    }

    protected function payrollAttendanceAccess(int $companyId): array
    {
        [$org, $scope, $permissions] = $this->payrollAccess($companyId);
        [, , , $attendanceBranches] = $this->authorize($companyId, 'attendance');
        [, , , $leaveBranches] = $this->authorize($companyId, 'leave');
        if ($attendanceBranches !== null || $leaveBranches !== null) {
            throw new DomainException('Company-wide attendance and leave access is required.');
        }
        return [$org, $scope, $permissions];
    }
}
