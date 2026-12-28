<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollAttendanceSheetModel;
use App\Modules\Payroll\Models\PayrollStatutoryReconciliationModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DomainException;

final class PayrollRunSnapshot
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function build(array $scope, array $company, int $draft, int $calculation, int $actor, DateTimeImmutable $now): array
    {
        if (BangladeshPayroll::supports($company)) {
            return $this->bangladesh($scope, $company, $draft, $calculation, $actor, $now);
        }
        $reconciliation = new PayrollStatutoryReconciliation($this->db);
        $context = $reconciliation->context($scope, $draft, $calculation);
        $reconciliation->requireCurrent($scope, $company, $context, $actor, $now);
        $saved = $context['calculation'];
        $provider = new PayrollStatutoryReconciliationModel($this->db);
        if (! $provider->ready() || $saved['counts']['blocked'] > 0 || $saved['counts']['calculated'] === 0) {
            throw new DomainException('Resolve all included employees before preparing final payroll.');
        }
        if ((new PayrollAttendanceSheetModel($this->db))->hasFiledPayslip($scope, $saved['month'])) {
            throw new DomainException('This payroll month already has a filed payslip or a final lock.');
        }
        $approved = $provider->latestForCalculation($scope, $calculation);
        $amounts = new PayrollStatutoryAmounts();
        $people = [];
        $totals = ['gross' => 0, 'reimbursements' => 0, 'deductions' => 0, 'statutory' => 0, 'employer' => 0, 'net' => 0];
        foreach ($saved['rows'] as $key => $row) {
            if ($row['state'] === 'excluded') {
                continue;
            }
            $id = (int) ($context['source']['people'][$key]['id'] ?? 0);
            $record = $approved[$id] ?? [];
            if (! str_starts_with($key, 'employee:') || $row['state'] !== 'calculated' || ($record['state'] ?? null) !== 'approved') {
                throw new DomainException('Every included employee needs an approved statutory reconciliation on this calculation.');
            }
            $reviewed = $amounts->totals($record, $row['totals']['beforeStatutory']);
            if ($reviewed['balance'] < 0) {
                throw new DomainException('An employee has a negative net amount.');
            }
            $money = array_intersect_key($row['totals'], array_flip(['gross', 'deductions', 'reimbursements'])) + [
                'statutory' => $reviewed['employee'], 'employer' => $reviewed['employer'], 'net' => $reviewed['balance'],
            ];
            foreach ($money as $field => $value) {
                $totals[$field] += $value;
            }
            $people[$id] = [
                'name' => $row['name'], 'number' => $row['number'], 'branch' => $row['branch'], 'branchId' => $row['branchId'],
                'payableUnits' => $row['payableUnits'], 'lines' => $row['lines'], 'money' => $money,
                'statutoryId' => (int) $record['id'], 'statutoryRevision' => (int) $record['revision'],
                'statutoryReview' => (int) $record['decision_by'], 'statutoryLines' => $amounts->lines($record),
            ];
        }
        if (count($people) !== $saved['counts']['calculated']) {
            throw new DomainException('The calculated employee roster could not be verified.');
        }
        ksort($people);
        return [
            'format' => 1, 'scope' => ['tenant' => (int) $scope['tenant_id'], 'company' => (int) $scope['company_id']],
            'companyName' => $company['name'], 'month' => $saved['month'], 'currency' => $saved['currency'], 'timezone' => $saved['timezone'],
            'draftId' => $draft, 'calculationId' => $calculation, 'calculationHash' => $context['saved']['source_hash'],
            'attendanceId' => $saved['attendanceId'], 'denominator' => $saved['denominator'], 'policies' => $saved['statutory'] ?? [],
            'totals' => $totals, 'people' => $people,
        ];
    }

    private function bangladesh(array $scope, array $company, int $draft, int $calculation, int $actor, DateTimeImmutable $now): array
    {
        $service = new BangladeshPayroll($this->db);
        $context = $service->context($scope, $draft, $calculation);
        $service->requireCurrent($scope, $company, $context, $actor, $now);
        $saved = $context['snapshot'];
        if ((new PayrollAttendanceSheetModel($this->db))->hasFiledPayslip($scope, $saved['month'])) {
            throw new DomainException('This payroll month already has a filed payslip or a final lock.');
        }
        $totals = ['gross' => 0, 'reimbursements' => 0, 'deductions' => 0, 'statutory' => 0, 'employer' => 0, 'net' => 0];
        $people = [];
        foreach ($service->approvedEntries($scope, $context, true) as $id => $item) {
            $row = $item['employee'];
            $record = $item['workpaper'];
            $withholding = (int) $record['withholding_minor'];
            $net = $row['totals']['beforeStatutory'] - $withholding;
            if ($withholding < 0 || $net < 0 || $net !== (int) $record['projected_net_minor']) {
                throw new DomainException('The approved withholding no longer reconciles to the calculated balance.');
            }
            $evidence = json_decode($record['withholding_evidence'] ?? '[]', true, flags: JSON_THROW_ON_ERROR);
            $money = array_intersect_key($row['totals'], array_flip(['gross', 'deductions', 'reimbursements'])) + [
                'statutory' => $withholding, 'employer' => 0, 'net' => $net,
            ];
            foreach ($money as $field => $amount) {
                $totals[$field] += $amount;
            }
            $people[$id] = [
                'name' => $row['name'], 'number' => $row['number'], 'branch' => $row['branch'], 'branchId' => $row['branchId'],
                'payableUnits' => $row['payableUnits'], 'lines' => $row['lines'], 'money' => $money,
                'statutoryId' => (int) $record['id'], 'statutoryRevision' => (int) $record['revision'],
                'statutoryReview' => (int) $record['reviewed_by'],
                'statutoryLines' => ['tds' => [
                    'employee' => $withholding, 'employer' => 0, 'policyId' => (int) $record['policy_id'],
                    'taxable' => (int) $record['taxable_minor'], 'calculation' => $evidence, 'reference' => $record['evidence_reference'],
                ]],
            ];
        }
        ksort($people);
        return [
            'format' => 1, 'scope' => ['tenant' => (int) $scope['tenant_id'], 'company' => (int) $scope['company_id']],
            'companyName' => $company['name'], 'month' => $saved['month'], 'currency' => 'BDT', 'timezone' => $saved['timezone'],
            'draftId' => $draft, 'calculationId' => $calculation, 'calculationHash' => $context['saved']['source_hash'],
            'attendanceId' => $saved['attendanceId'], 'denominator' => $saved['denominator'], 'policies' => $saved['statutory'],
            'totals' => $totals, 'people' => $people,
        ];
    }

    public function encode(array $snapshot): string
    {
        return json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function fingerprint(array $snapshot): string
    {
        return hash('sha256', $this->encode($snapshot));
    }

    public function read(array $run): array
    {
        if (! hash_equals($run['source_hash'], hash('sha256', $run['snapshot']))) {
            throw new DomainException('The saved final payroll snapshot failed verification.');
        }
        $data = json_decode($run['snapshot'], true, flags: JSON_THROW_ON_ERROR);
        if (($data['format'] ?? null) !== 1 || ($data['month'] ?? null) !== $run['month_start']
            || ($data['scope'] ?? null) !== ['tenant' => (int) $run['tenant_id'], 'company' => (int) $run['company_id']]
            || ($data['calculationId'] ?? null) !== (int) $run['calculation_id'] || ($data['draftId'] ?? null) !== (int) $run['draft_id']) {
            throw new DomainException('The final payroll snapshot does not match its source scope.');
        }
        return $data;
    }
}
