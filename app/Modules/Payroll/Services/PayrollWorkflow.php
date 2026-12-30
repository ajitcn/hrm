<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollAttendanceSheetModel;
use App\Modules\Payroll\Models\PayrollDraftRunModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Models\PayrollProgressModel;
use CodeIgniter\Database\BaseConnection;

final class PayrollWorkflow
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function progress(array $org, array $permissions, string $month): array
    {
        $company = (int) $org['id'];
        $scope = ['tenant_id' => (int) $org['tenant_id'], 'company_id' => $company];
        $date = $month . '-01';
        $attendance = in_array('attendance', $permissions, true);
        $full = $attendance && in_array('leave', $permissions, true);
        $finals = new PayrollFinalRunModel($this->db);
        $supported = $full && PayrollStatutoryPolicies::supportsCountry($org);
        $canFinalize = $supported && $finals->ready();
        $final = $canFinalize ? $finals->activeStatus($scope, $date) : null;
        $latest = $attendance && (new PayrollDraftRuns($this->db))->storageReady()
            ? (new PayrollDraftRunModel($this->db))->latest($scope, $date) : null;
        $draft = (int) ($final['draft_id'] ?? $latest['id'] ?? 0);
        $lock = $full && $draft ? (new PayrollAttendanceSheetModel($this->db))->currentLock($scope, $date) : null;
        $calculation = $final['calculation_id'] ?? ($lock
            ? (new PayrollProgressModel($this->db))->calculation($scope, $draft, $lock['event']) : null);
        return compact('attendance', 'full', 'supported', 'canFinalize', 'latest', 'draft', 'lock', 'calculation', 'final');
    }

    /** Navigation is advisory. Only the existing stage services decide whether a write is valid. */
    public function guide(array $org, array $progress, string $month, string $stage, ?int $branch): array
    {
        $base = 'organization/' . (int) $org['id'] . '/payroll';
        $period = ['month' => $month];
        $filters = $period + ($branch ? ['branch' => (string) $branch] : []);
        ['attendance' => $attendance, 'full' => $full, 'supported' => $supported, 'canFinalize' => $canFinalize,
            'latest' => $latest, 'draft' => $draft, 'lock' => $lock, 'calculation' => $calculation, 'final' => $final] = $progress;
        $locked = ($final['state'] ?? '') === 'locked';
        $calcPath = "drafts/$draft/calculation";
        $saved = "$calcPath/$calculation";
        $countryPath = BangladeshPayroll::supports($org) ? 'bangladesh' : 'statutory';
        $statutoryReady = $supported && $this->db->tableExists($countryPath === 'bangladesh'
            ? 'hr_payroll_bd_workpapers' : 'hr_payroll_statutory_reconciliations');

        $steps = [];
        $add = static function (string $key, string $label, string $detail, ?string $path, array $fields = [])
            use (&$steps, $stage, $base): void {
            $steps[$key] = [
                'label' => $label, 'detail' => $detail, 'current' => $key === $stage,
                'path' => $path === null ? null : "$base/$path", 'fields' => $fields,
                'href' => $path === null ? null : site_url("$base/$path") . ($fields ? '?' . http_build_query($fields) : ''),
            ];
        };
        if ($attendance) {
            $add('attendance', 'Attendance', 'Branches become ready automatically after month-end. Resolve exceptions and reopened reviews.',
                'preparation', $filters + ['view' => 'attendance']);
        }
        $add('salaries', 'Salaries', 'Check pay and deductions. Use the employee menu to make changes before capturing a draft.',
            'preparation', $filters + ['view' => 'inputs']);
        $add('inputs', 'Adjustments', 'Add any bonuses, reimbursements or one-time deductions.',
            'inputs', $period + ($branch ? ['branch_id' => (string) $branch] : []));
        if ($attendance) {
            $add('draft', 'Draft', 'Capture a fresh draft after changing inputs. Drafts cover all branches.', 'drafts', $period);
        }
        if ($full) {
            $add('reconcile', 'Payable days', 'Resolve exceptions. A separate reviewer can approve all eligible days before locking attendance.',
                $draft ? "drafts/$draft/attendance" : null);
            $add('calculate', 'Calculation', 'Check gross earnings and deductions. Save the calculation before statutory review.',
                $calculation ? $saved : ($lock ? $calcPath : null));
            if ($supported) {
                $add('statutory', 'Statutory', 'Check the applicable rules and obtain the required statutory reviews.',
                    $calculation && $statutoryReady ? "$saved/$countryPath" : null);
                $add('approval', 'Review & lock', 'Submit for separate approval. The reviewer selects all employees and locks the run before payment.',
                    $final ? 'final/' . $final['id'] : ($calculation && $canFinalize && $statutoryReady ? "$saved/final" : null));
                $add('payment', 'Pay & slips', 'Confirm the external payment and publish the payslips separately.',
                    $locked ? 'final/' . $final['id'] : null);
            }
        }

        $status = match (true) {
            $locked => 'Locked · ' . ($final['settled_at'] ? 'Payment recorded' : 'Check payment')
                . ' · ' . ($final['published_at'] ? 'Payslips published' : 'Payslips unpublished'),
            $final !== null => 'Awaiting separate approval',
            $calculation !== null => 'Calculation saved',
            $lock !== null => 'Attendance locked',
            $draft !== 0 => 'Draft ' . $latest['revision'] . ' captured',
            default => 'Review inputs',
        };
        $resume = match (true) {
            $stage === 'approval' && ! $locked, $stage === 'statutory' && ! $final => null,
            $locked => 'payment',
            $final !== null => 'approval',
            $calculation && $statutoryReady => 'statutory',
            $lock !== null && isset($steps['calculate']) => 'calculate',
            $draft && $full => 'reconcile',
            $stage === 'attendance' => 'salaries',
            in_array($stage, ['salaries', 'inputs'], true) && $attendance => 'draft',
            default => null,
        };
        $phases = [];
        $currentSteps = [];
        foreach ([
            'Check inputs' => ['attendance', 'salaries', 'inputs'],
            'Calculate pay' => ['draft', 'reconcile', 'calculate'],
            'Review & pay' => ['statutory', 'approval', 'payment'],
        ] as $title => $keys) {
            $items = array_intersect_key($steps, array_flip($keys));
            if (! $items) {
                continue;
            }
            // Enter through a permitted step, preferring the saved run over starting again.
            $active = isset($items[$stage]);
            $links = array_filter(array_column($items, 'href'));
            $phases[] = [
                'title' => $title, 'number' => count($phases) + 1, 'active' => $active, 'items' => $items,
                'href' => $items[$resume]['href'] ?? ($links[0] ?? null),
            ];
            if ($active) {
                $currentSteps = $items;
            }
        }
        $next = $steps[$resume] ?? null;
        return [
            'summary' => $calculation && $stage !== 'summary' ? [
                'href' => site_url("$base/preparation") . '?' . http_build_query($filters + ['view' => 'summary']),
            ] : null,
            'steps' => $steps, 'phases' => $phases, 'status' => $status, 'month' => display_month($month),
            'currentSteps' => $currentSteps,
            'detail' => $steps[$stage]['detail'] ?? 'Saved payroll figures for the selected month. Changes to live inputs do not update a saved calculation.',
            'resume' => $resume !== $stage && isset($next['path']) ? $next : null,
            'locked' => $locked,
        ];
    }
}
