<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeOffboardingModel;
use App\Modules\Employees\Services\EmployeeSectionPresenter;
use App\Modules\Organizations\Models\AccessAuditModel;
use App\Modules\Payroll\Models\ExitSettlementModel;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Payroll\Services\ExitComponentCalculator;
use App\Modules\Payroll\Services\ExitSettlementHistoryPresenter;
use App\Modules\Payroll\Services\ExitSettlements;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeZone;
use DomainException;

final class ExitSettlementController extends PayrollOrganizationController
{
    public function index(int $company, int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAccess($company);
            $employee = (new EmployeeModel())->requireInOrganization($scope, $id);
            $case = (new EmployeeOffboardingModel())->latest($employee);
            if ((int) $employee['user_id'] === (int) auth()->id() || ($case['state'] ?? '') !== 'exited' || $employee['active']) {
                return $this->denied();
            }
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$company/payroll/exit-settlement/$id";
        $history = (new ExitSettlementModel())->history($employee, (int) $case['id']);
        $current = $history[0] ?? null;
        $manualSettlement = [];
        if ($current === null && in_array($case['settlement'], ['in_review', 'closed'], true)) {
            $event = 'employee_offboarding.settlement';
            $manualReason = (new AccessAuditModel())->reasonsForSubjects($scope, [(int) $case['id']], [$event])[$case['id']][$event] ?? null;
            $manualSettlement = array_filter([
                'Status' => $case['settlement'] === 'closed' ? 'External settlement recorded' : 'In review',
                'External settlement reference' => $case['settlement_reference'],
                'Settlement status reason' => $manualReason,
            ], static fn (?string $value): bool => $value !== null && $value !== '');
        }
        $currency = $current['currency'] ?? $org['currency'];
        $actions = $current === null || $case['settlement'] === 'closed' ? []
            : (new ExitSettlements(db_connect()))->actions($current, $permissions, (int) auth()->id());
        $canCreate = $case['settlement'] !== 'closed' && ($current === null || $current['state'] === 'returned');
        $primary = $canCreate ? ['Create workpaper', '#exit-workpaper']
            : ($actions === [] ? null : [isset($actions['settled']) ? 'Record settlement' : 'Review workpaper', '#exit-settlement-action']);
        $previous = $current === null ? [] : json_decode($current['components'], true, flags: JSON_THROW_ON_ERROR);
        $evidence = empty($current['calculation_evidence']) ? [] : json_decode($current['calculation_evidence'], true, flags: JSON_THROW_ON_ERROR)['lines'];
        $money = static fn ($minor): string => EmployeePayrollProfilePresenter::money((int) $minor, $currency);
        $lines = [];
        foreach (ExitSettlements::EARNINGS + ExitSettlements::RECOVERIES as $key => $label) {
            $basis = $evidence[$key] ?? null;
            $lines[] = ['key' => $key, 'label' => $label, 'amount' => $money($previous[$key] ?? 0),
                'value' => $basis === null ? EmployeePayrollProfilePresenter::decimal((int) ($previous[$key] ?? 0)) : '',
                'basis' => $basis === null ? null : EmployeePayrollProfilePresenter::decimal($basis['units_hundredths']) . ' × ' . $money($basis['rate_minor']),
                'calculation' => isset(ExitComponentCalculator::COMPONENTS[$key]) ? [
                    'label' => ExitComponentCalculator::COMPONENTS[$key],
                    'units' => $basis === null ? '' : EmployeePayrollProfilePresenter::decimal($basis['units_hundredths']),
                    'rate' => $basis === null ? '' : EmployeePayrollProfilePresenter::decimal($basis['rate_minor']),
                ] : null,
            ];
        }
        $summary = $current === null ? [] : [
            'Status' => ExitSettlements::STATES[$current['state']], 'Approval reference' => $current['basis_reference'],
            'Earnings' => $money($current['earnings_minor']), 'Recoveries' => $money($current['recoveries_minor']),
            'Net balance' => $money($current['balance_minor']),
            'External settlement reference' => $current['payment_reference'],
        ];
        $regular = array_map(static fn (array $run): array => [
            'label' => substr($run['month_start'], 0, 7), 'href' => site_url("organization/$company/payroll/final/{$run['id']}"),
            'icon' => 'file', 'quiet' => true,
        ], (new PayrollFinalEmployeeModel())->unsettled($employee));
        $collection = (new ExitSettlementHistoryPresenter())->collection($history, new DateTimeZone($org['timezone']));
        $profile = (new EmployeeSectionPresenter())->prepare(compact('employee', 'scope', 'permissions'), 'exit-settlement', [
            ['label' => 'Last working day', 'count' => display_date($case['last_working_day'])],
        ], display: [
            'links' => [['label' => 'Full and final settlement', 'href' => site_url($path), 'icon' => 'deduction', 'current' => true]],
        ]);
        return $this->page(compact('org', 'permissions', 'current', 'path', 'actions', 'canCreate',
            'summary', 'lines', 'regular', 'collection', 'currency', 'manualSettlement') + $profile + [
            'section' => 'payroll-final', 'pageTitle' => 'Full and final settlement', 'featureView' => 'App\Modules\Payroll\Views\exit_settlement',
            'primaryRecordAction' => $primary === null ? null : ['label' => $primary[0], 'href' => $primary[1], 'editor' => true, 'icon' => 'audit'],
            'confirmedAmount' => EmployeePayrollProfilePresenter::decimal(abs((int) ($current['balance_minor'] ?? 0))),
        ]);
    }

    public function save(int $company, int $employee)
    {
        try {
            [, $scope, $permissions] = $this->payrollAccess($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $back = site_url("organization/$company/payroll/exit-settlement/$employee");
        try {
            $workflow = new ExitSettlements(db_connect());
            $form = $this->request->getPost();
            if (($form['action'] ?? '') === 'submit') {
                $workflow->submit($scope, $employee, (int) auth()->id(), $form);
            } else {
                $workflow->change($scope, $employee, (int) auth()->id(), $permissions, $form);
            }
            return redirect()->to($back)->with('admin_notice', 'Exit settlement updated.');
        } catch (DomainException $error) {
            return redirect()->to($back)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            return $this->payrollWriteError($back, $error);
        }
    }
}
