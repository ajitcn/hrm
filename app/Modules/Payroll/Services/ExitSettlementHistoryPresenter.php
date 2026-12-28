<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use DateTimeZone;

final class ExitSettlementHistoryPresenter
{
    public function collection(array $history, DateTimeZone $zone): array
    {
        $rows = [];
        foreach ($history as $version) {
            $state = $version['state'];
            $status = ['badge' => ExitSettlements::STATES[$state], 'tone' => match ($state) {
                'returned' => 'danger', 'approved' => 'success', 'settled' => 'info', default => 'warning',
            }];
            $reasons = array_filter([
                'Submission reason' => $version['reason'],
                ($state === 'returned' ? 'Return reason' : 'Approval reason') => $version['review_reason'],
                'External settlement reason' => $version['settlement_reason'],
            ], static fn (?string $reason): bool => $reason !== null && $reason !== '');
            $prepared = (new DateTimeImmutable($version['prepared_at']))->setTimezone($zone);
            $rows[] = ['name' => 'Version ' . $version['version'], 'cells' => [
                $status, ['date' => $prepared->format(DATE_ATOM), 'dateLabel' => $prepared->format('d-m-Y, H:i T')], $reasons,
            ]];
        }
        return [
            'key' => 'employee-exit-settlement', 'heading' => 'Workpaper history', 'nameColumn' => 'Workpaper',
            'columns' => ['Status', 'Prepared at', 'Reasons'], 'rows' => $rows, 'readOnly' => true,
            'cellViews' => [2 => 'App\\Modules\\Payroll\\Views\\exit_settlement_reasons'],
            'meta' => RecordQuery::countLabel(count($rows), count($rows), 'version', 'versions'),
            'empty' => 'No workpaper versions yet.',
        ];
    }
}
