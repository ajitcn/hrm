<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollAttendanceEventModel;
use App\Modules\Payroll\Models\PayrollAttendanceLineModel;
use App\Modules\Payroll\Models\PayrollAttendanceSheetModel;
use App\Modules\Payroll\Models\PayrollDraftRunModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class PayrollDraftRemoval
{
    public const ACTION = [
        'label' => 'Remove draft', 'href' => '#remove-payroll-draft', 'editor' => true, 'tone' => 'danger',
    ];

    public function __construct(private BaseConnection $db)
    {
    }

    public function confirmation(array $scope, array $draft, array $permissions): ?array
    {
        if (! $this->allowed($permissions) || ! (new PayrollDraftRunModel($this->db))->supportsRemoval()) {
            return null;
        }
        $token = $this->token($scope, $draft);
        if ($token === null) {
            return null;
        }
        return [
            'path' => 'organization/' . (int) $scope['company_id'] . '/payroll/drafts/' . (int) $draft['id'] . '/remove',
            'title' => 'Draft ' . $draft['revision'] . ' · ' . display_month(substr($draft['month_start'], 0, 7)),
            'token' => $token,
        ];
    }

    public function remove(array $scope, int $actor, int $id, string $token, string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 250) {
            throw new DomainException('Enter a removal reason of up to 250 characters.');
        }
        $admin = new Administration($this->db);
        return $admin->write(function () use ($scope, $actor, $id, $token, $reason, $admin): string {
            // Serialize with draft capture, attendance edits and payroll locks.
            $organizations = new OrganizationReadModel($this->db);
            $organizations->lock($scope);
            $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
            $model = new PayrollDraftRunModel($this->db);
            if (! $company || ! $this->allowed(AdminAccess::organizationAccess($actor, $company)['company'])
                || ! $model->supportsRemoval()) {
                throw new DomainException('Company-wide payroll attendance review access is required.');
            }
            $draft = $model->includingRemoved($scope, $id);
            if (! $draft) {
                throw new DomainException('Payroll draft unavailable.');
            }
            $month = substr($draft['month_start'], 0, 7);
            if (isset($draft['removed_at'])) {
                if ((int) $draft['removed_by'] === $actor && $draft['removal_reason'] === $reason) {
                    return $month;
                }
                throw new DomainException('This draft has already been removed.');
            }
            $current = $this->token($scope, $draft);
            if ($current === null || ! hash_equals($current, $token)
                || ! $model->archive($scope, $id, $actor, $reason, Administration::now())) {
                throw new DomainException('The draft changed or is protected. Reload payroll before continuing.');
            }
            $admin->record($actor, 'payroll_draft.removed', $id, $scope, [
                'month_start' => $draft['month_start'], 'revision' => $draft['revision'],
            ], ['removed' => true, 'reason' => $reason]);
            return $month;
        });
    }

    private function allowed(array $permissions): bool
    {
        return in_array(PayrollAttendanceReconciliation::REVIEW, $permissions, true)
            && array_diff(PayrollAttendanceReconciliation::PERMISSIONS, $permissions) === [];
    }

    private function token(array $scope, array $draft): ?string
    {
        $sheets = new PayrollAttendanceSheetModel($this->db);
        $month = $draft['month_start'];
        $sheet = $sheets->forDraft($scope, (int) $draft['id']);
        if ($sheets->lockedForMonth($scope, $month) || $sheets->hasFiledPayslip($scope, $month)
            || ($sheet && (new PayrollAttendanceEventModel($this->db))->wasLocked($scope, (int) $sheet['id']))) {
            return null;
        }
        // Employee line changes are append-only and do not advance the worksheet version.
        $last = $sheet ? (new PayrollAttendanceLineModel($this->db))->lastChange($scope, $sheet) : 0;
        return hash('sha256', implode('|', [$draft['id'], $draft['source_hash'], $sheet['version'] ?? 0, $last]));
    }
}
