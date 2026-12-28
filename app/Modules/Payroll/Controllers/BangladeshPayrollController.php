<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Payroll\Models\BangladeshPayrollModel;
use App\Modules\Payroll\Services\BangladeshPayroll;
use App\Modules\Payroll\Services\PayrollFinalRuns;
use App\Modules\Payroll\Services\PayrollRunNavigation;
use App\Modules\Payroll\Services\PayrollStatutoryReconciliation;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DomainException;

final class BangladeshPayrollController extends PayrollOrganizationController
{
    public function index(int $company, int $draft, int $calculation, ?int $employee = null)
    {
        try {
            [$org, $scope, $permissions] = $this->access($company);
            $workflow = new BangladeshPayroll(db_connect());
            $context = $workflow->context($scope, $draft, $calculation);
            $person = $employee === null ? null : (new EmployeeModel())->requireInOrganization($scope, $employee);
            $subject = $employee === null ? null : $workflow->subject($context, $employee);
        } catch (DomainException) {
            return $this->denied();
        }

        $path = $this->path($company, $draft, $calculation);
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $search = RecordQuery::filters($this->request->getGet('q'), null, [])['q'];
        $records = [];
        if ($employee === null) {
            foreach ($context['snapshot']['rows'] as $key => $row) {
                if ($row['state'] !== 'calculated' || ! str_starts_with($key, 'employee:')
                    || ($search !== '' && mb_stripos($row['name'] . ' ' . ($row['number'] ?? ''), $search) === false)) {
                    continue;
                }
                $records[] = [
                    'name' => $row['name'], 'subtitle' => $row['number'] ?? '',
                    'cells' => [['badge' => $row['branch']], $this->money($row['totals']['beforeStatutory'])],
                    'actions' => [['label' => 'Open workpaper', 'href' => site_url($path . '/' . substr($key, 9)),
                        'quiet' => true, 'icon' => 'file']],
                ];
            }
        }

        $history = $employee === null ? [] : (new BangladeshPayrollModel())->history($scope, $calculation, $employee);
        $current = $history[0] ?? null;
        $state = $current['state'] ?? '';
        $actor = (int) auth()->id();
        $otherEmployee = $person !== null && (int) $person['user_id'] !== $actor;
        $canPrepare = $otherEmployee && in_array(PayrollStatutoryReconciliation::PREPARE, $permissions, true)
            && ! in_array($state, ['pending', 'approved'], true);
        $canReview = $otherEmployee && $current !== null && (int) $current['prepared_by'] !== $actor
            && in_array(PayrollStatutoryReconciliation::REVIEW, $permissions, true);
        $decisions = $canReview ? match ($state) {
            'pending' => ['approved' => 'Approve amounts', 'returned' => 'Return for changes'],
            'approved' => ['voided' => 'Void approval'],
            default => [],
        } : [];
        $amountColumns = ['taxable_minor' => 'Taxable pay', 'withholding_minor' => 'Income tax withholding', 'projected_net_minor' => 'Projected balance'];
        $versions = array_map(function (array $version) use ($amountColumns): array {
            $amounts = [];
            foreach ($amountColumns as $field => $label) {
                $amounts[$label] = $this->money((int) $version[$field]);
            }
            $status = match ($version['state']) {
                'pending' => ['badge' => 'Awaiting review', 'tone' => 'warning'],
                'approved' => ['badge' => 'Approved', 'tone' => 'success'],
                'returned' => ['badge' => 'Returned', 'tone' => 'warning'],
                'voided' => ['badge' => 'Voided', 'tone' => 'danger'],
                default => ['badge' => ucfirst($version['state']), 'tone' => 'neutral'],
            };
            return $version + compact('amounts', 'status');
        }, $history);

        return $this->page(compact('org', 'permissions', 'path', 'subject', 'versions', 'current', 'canPrepare', 'decisions') + [
            'section' => 'payroll-bangladesh', 'navigationKey' => 'payroll-preparation',
            'pageTitle' => 'Bangladesh payroll workpaper', 'featureView' => 'App\Modules\Payroll\Views\bangladesh_payroll',
            'calculationUrl' => site_url("organization/$company/payroll/drafts/$draft/calculation/$calculation"),
            'finalUrl' => site_url("organization/$company/payroll/drafts/$draft/calculation/$calculation/final"),
            'policyUrl' => site_url("organization/$company/payroll/statutory"),
            'policy' => $workflow->policy($context),
            'exportUrl' => $employee === null && in_array(PayrollFinalRuns::SETTLE, $permissions, true) ? site_url("$path/export") : null,
            'period' => display_month(substr($context['snapshot']['month'], 0, 7)),
            'payrollMenuMonth' => substr($context['snapshot']['month'], 0, 7),
            'runNavigation' => PayrollRunNavigation::forDraft($company, $draft, $context['snapshot']['month'], 'statutory', [
                'calculation' => site_url("organization/$company/payroll/drafts/$draft/calculation/$calculation"),
                'statutory' => site_url($path),
                'final' => site_url("organization/$company/payroll/drafts/$draft/calculation/$calculation/final"),
            ]),
            'collection' => [
                'key' => 'bangladesh-payroll-workpapers', 'heading' => 'Employee workpapers', 'nameColumn' => 'Employee',
                'columns' => ['Branch', 'Draft balance before withholding'], 'responsiveRows' => true,
                'rows' => array_slice($records, ($page - 1) * 25, 25),
                'meta' => RecordQuery::countLabel(count($records), count($records), 'matching employee', 'matching employees'),
                'empty' => 'No employees match this calculation and search.',
            ],
            'pager' => ['page' => $page, 'more' => count($records) > $page * 25, 'filters' => array_filter(['q' => $search])],
            'recordSearch' => ['q' => $search, 'activeCount' => (int) ($search !== ''), 'path' => $path,
                'label' => 'Employee name or number', 'resetUrl' => site_url($path)],
            'employeeBalance' => $subject === null ? null : $this->money($subject['totals']['beforeStatutory']),
            'primaryRecordAction' => $canPrepare ? ['label' => 'Submit amounts', 'href' => '#bangladesh-submit', 'editor' => true, 'icon' => 'plus'] : null,
            'writePath' => $employee === null ? null : "$path/$employee", 'requestKey' => bin2hex(random_bytes(16)),
        ]);
    }

    public function save(int $company, int $draft, int $calculation, int $employee)
    {
        try {
            [, $scope] = $this->access($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $target = site_url($this->path($company, $draft, $calculation) . "/$employee");
        try {
            (new BangladeshPayroll(db_connect()))->change($scope, $draft, $calculation, $employee, (int) auth()->id(),
                $this->request->getPost(), new DateTimeImmutable());
            return redirect()->to($target)->with('admin_notice', 'Bangladesh payroll workpaper updated.');
        } catch (DomainException $error) {
            return redirect()->to($target)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            return $this->payrollWriteError($target, $error);
        }
    }

    private function access(int $company): array
    {
        [$org, $scope, $permissions] = $this->payrollAttendanceAccess($company);
        if (! BangladeshPayroll::supports($org) || ! db_connect()->tableExists('hr_payroll_bd_workpapers')
            || ! db_connect()->fieldExists('policy_id', 'hr_payroll_bd_workpapers')) {
            throw new DomainException('Bangladesh payroll workpapers are unavailable.');
        }
        return [$org, $scope, $permissions];
    }

    private function path(int $company, int $draft, int $calculation): string
    {
        return "organization/$company/payroll/drafts/$draft/calculation/$calculation/bangladesh";
    }

    private function money(int $minor): string
    {
        return 'BDT ' . ($minor < 0 ? '−' : '') . number_format(intdiv(abs($minor), 100)) . '.' . str_pad((string) (abs($minor) % 100), 2, '0', STR_PAD_LEFT);
    }
}
