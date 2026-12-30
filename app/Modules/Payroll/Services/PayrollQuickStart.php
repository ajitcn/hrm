<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollAttendanceSheetModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;

final class PayrollQuickStart
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function form(array $scope, array $org, DateTimeImmutable $month): ?array
    {
        $runs = new PayrollDraftRuns($this->db);
        if (! $runs->storageReady() || ! $this->db->tableExists('hr_payroll_attendance_sheets')
            || ! $this->db->tableExists('hr_payroll_attendance_events')) {
            return null;
        }

        // A filter changes the employee list, never the snapshot or its confirmation count.
        $snapshot = $runs->preview($scope, $org, $month);
        if (! $snapshot['people']) {
            return null;
        }

        $ended = $month->modify('+1 month') <= new DateTimeImmutable('now', $month->getTimezone());
        return [
            'ended' => $ended,
            'label' => $ended ? 'Prepare payroll' : 'Save monthly draft',
            'button' => $ended ? 'Prepare & review days' : 'Save draft',
            'path' => 'organization/' . (int) $scope['company_id'] . '/payroll/drafts',
            'count' => count($snapshot['people']),
            'fields' => [
                'month' => $month->format('Y-m'), 'source_hash' => $runs->hash($snapshot),
                'request_key' => bin2hex(random_bytes(16)), 'next' => $ended ? 'attendance' : 'draft',
            ],
        ];
    }

    public function start(array $scope, int $actor, string $month, string $key, string $hash, string $reason, string $leavePay = 'review'): int
    {
        // Both services use this connection. A blocked attendance review must roll back the draft too.
        return (new Administration($this->db))->write(function () use ($scope, $actor, $month, $key, $hash, $reason, $leavePay): int {
            $id = (new PayrollDraftRuns($this->db))->capture($scope, $actor, $month, $key, $hash, $reason);
            if ((new PayrollAttendanceSheetModel($this->db))->forDraft($scope, $id) === null) {
                (new PayrollAttendanceReconciliation($this->db))->workflow(
                    $scope, $id, $actor, 'open', 0, $reason, new DateTimeImmutable(), $leavePay,
                );
            }

            return $id;
        });
    }
}
