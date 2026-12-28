<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Organizations\Models\AccessAuditModel;
use DateTimeImmutable;
use DateTimeZone;

final class EmployeeOffboardingHistory
{
    private const LABELS = [
        'offboarding_notice' => 'Resignation recorded',
        'offboarding_review' => 'Notice and clearance updated',
        'offboarding_withdraw' => 'Resignation withdrawn',
        'offboarding_settlement' => 'Settlement status updated',
        'asset_assigned' => 'Asset assigned',
        'asset_returned' => 'Asset returned',
        'exited' => 'Exit recorded',
    ];

    public function collection(array $employee, bool $canViewSettlement, ?array $attendanceBranches, DateTimeZone $zone): array
    {
        $labels = self::LABELS;
        if (! $canViewSettlement) {
            unset($labels['offboarding_settlement']);
        }
        $events = [];
        foreach ((new EmployeeHistoryModel())->recentEvents($employee, array_keys($labels), 10) as $row) {
            $reason = json_decode($row['details'], true)['reason'] ?? '';
            if (is_string($reason) && $reason !== '') {
                $events[] = ['label' => $labels[$row['kind']], 'reason' => $reason, 'recorded' => $row['created_at']];
            }
        }
        foreach ((new AccessAuditModel())->offboardingCheckoutReasons($employee, $attendanceBranches) as $row) {
            $events[] = ['label' => 'Tap Out recorded', 'reason' => $row['reason'], 'recorded' => $row['occurred_at']];
        }
        usort($events, static fn (array $left, array $right): int => strcmp($right['recorded'], $left['recorded']));
        $rows = [];
        foreach (array_slice($events, 0, 10) as $event) {
            $recorded = (new DateTimeImmutable($event['recorded'], new DateTimeZone('UTC')))->setTimezone($zone);
            $rows[] = ['name' => $event['label'], 'cells' => [
                ['date' => $recorded->format(DATE_ATOM), 'dateLabel' => $recorded->format('d-m-Y, H:i T')],
                $event['reason'],
            ]];
        }
        return [
            'key' => 'offboarding-history', 'heading' => 'Offboarding history', 'nameColumn' => 'Change',
            'columns' => ['Recorded at', 'Reason'], 'rows' => $rows, 'readOnly' => true, 'responsiveRows' => true,
            'empty' => 'No offboarding reasons have been recorded yet.',
        ];
    }
}
