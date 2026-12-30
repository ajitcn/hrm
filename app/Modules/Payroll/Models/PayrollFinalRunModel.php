<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class PayrollFinalRunModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_final_runs';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'calculation_id', 'draft_id', 'month_start', 'active_slot', 'state',
        'source_hash', 'snapshot', 'request_key', 'prepared_by', 'prepared_at', 'prepare_reason',
    ];

    public function ready(): bool
    {
        return $this->db->tableExists($this->table) && $this->db->tableExists('hr_payroll_final_employees');
    }

    public function record(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->where('id', $id)->get(1)->getRowArray();
    }

    public function active(array $scope, string $month): ?array
    {
        return $this->inOrganization($scope)->where(['month_start' => $month, 'active_slot' => 1])->get(1)->getRowArray();
    }

    public function lockedForMonth(array $scope, string $month): ?array
    {
        return $this->inOrganization($scope)->where([
            'month_start' => $month, 'active_slot' => 1, 'state' => 'locked',
        ])->get(1)->getRowArray();
    }

    public function activeStatus(array $scope, string $month): ?array
    {
        return $this->inOrganization($scope)->select('id, state, settled_at, published_at, draft_id, calculation_id')
            ->where(['month_start' => $month, 'active_slot' => 1])->get(1)->getRowArray();
    }

    public function locked(array $scope, string $month): bool
    {
        return $this->db->tableExists($this->table) && $this->inOrganization($scope)->where([
            'month_start' => $month, 'active_slot' => 1, 'state' => 'locked',
        ])->countAllResults() > 0;
    }

    public function request(array $scope, int $actor, string $key): ?array
    {
        return $this->inOrganization($scope)->where(['prepared_by' => $actor, 'request_key' => $key])->get(1)->getRowArray();
    }

    public function register(array $scope, string $state, ?string $month, int $offset): array
    {
        $query = $this->inOrganization($scope)->select('id, month_start, state, active_slot, prepared_at, decided_at, published_at, settled_at, paid_on');
        // An unlocked run has no delivery tasks, even when its timestamps are empty.
        $condition = match ($state) {
            'unreconciled' => 'settled_at IS NULL',
            'reconciled' => 'settled_at IS NOT NULL',
            'unpublished' => 'published_at IS NULL',
            'published' => 'published_at IS NOT NULL',
            default => null,
        };
        if ($condition !== null) {
            $query->where('state', 'locked')->where($condition);
        } elseif ($state !== '') {
            $query->where('state', $state);
        }
        if ($month !== null) {
            $query->where('month_start', $month);
        }
        return $query->orderBy('month_start', 'DESC')->orderBy('id', 'DESC')->get(26, $offset)->getResultArray();
    }

    public function registerCounts(array $scope, ?string $month): array
    {
        // Count the whole selected period without fetching salary snapshots.
        $query = $this->inOrganization($scope)
            ->select('state, COUNT(*) AS runs, COUNT(settled_at) AS reconciled, COUNT(published_at) AS published', false)
            ->groupBy('state');
        if ($month !== null) {
            $query->where('month_start', $month);
        }
        $counts = ['' => 0, 'pending' => 0, 'locked' => 0, 'unreconciled' => 0, 'unpublished' => 0];
        foreach ($query->get()->getResultArray() as $row) {
            $total = (int) $row['runs'];
            $counts[''] += $total;
            $counts[$row['state']] = $total;
            if ($row['state'] === 'locked') {
                $counts['unreconciled'] = $total - (int) $row['reconciled'];
                $counts['unpublished'] = $total - (int) $row['published'];
            }
        }
        return $counts;
    }

    public function change(array $scope, int $id, array $expected, array $changes): bool
    {
        $this->inOrganization($scope)->where(['id' => $id] + $expected)->update($changes);
        return $this->db->affectedRows() === 1;
    }

    public function paymentReferenceExists(array $scope, string $reference): bool
    {
        return $this->inOrganization($scope)->where('payment_reference', $reference)->countAllResults() > 0;
    }

    public function settledBetween(array $scope, string $from, string $until): array
    {
        return $this->inOrganization($scope)->where(['state' => 'locked', 'paid_on >=' => $from, 'paid_on <' => $until])
            ->where('settled_at IS NOT NULL')->orderBy('paid_on')->orderBy('id')->get()->getResultArray();
    }
}
