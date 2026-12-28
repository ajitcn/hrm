<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Payroll\Services\PayrollPreparation;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeZone;
use DomainException;

abstract class PayrollOrganizationController extends OrganizationController
{
    protected function page(array $data)
    {
        $tabs = [];
        $items = [
            'payroll-preparation' => ['Payroll preparation', 'preparation', 'deduction'],
            'payroll-inputs' => ['One-time payroll inputs', 'inputs', 'file'],
            'salary-loans' => ['Salary loans', 'loans', 'list'],
            'payroll-final' => ['Final payroll', 'final', 'audit'],
        ];
        $current = $data['navigationKey'] ?? $data['section'] ?? '';
        if ((isset($items[$current]) || $current === 'payroll-statutory') && isset($data['org'])) {
            $org = $data['org'];
            $companyPermissions = AdminAccess::organizationAccess((int) auth()->id(), $org)['company'];
            if (array_diff(['employees', 'payroll_inputs'], $companyPermissions) === []) {
                if (array_diff(['attendance', 'leave'], $companyPermissions) !== []) {
                    unset($items['payroll-final']);
                }
                $month = PayrollPreparation::month(
                    $data['payrollMenuMonth'] ?? $this->request->getGet('month'), new DateTimeZone($org['timezone']),
                );
                $query = $month === null ? '' : '?' . http_build_query(['month' => $month->format('Y-m')]);
                foreach ($items as $section => [$label, $path, $icon]) {
                    $tabs[] = [
                        'label' => $label, 'icon' => $icon, 'href' => site_url("organization/{$org['id']}/payroll/$path") . $query,
                        'current' => $current === $section,
                    ];
                }
            }
        }

        return parent::page($data + ['workspaceClass' => 'payroll-workspace', 'workspaceTabs' => $tabs]);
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
