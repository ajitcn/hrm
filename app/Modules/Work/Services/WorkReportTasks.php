<?php

namespace App\Modules\Work\Services;

use App\Modules\Work\Models\WorkTaskUpdateModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class WorkReportTasks
{
    public function __construct(private BaseConnection $db)
    {
    }

    public static function selectedIds(mixed $input): array
    {
        if (! is_array($input) || count($input) > 20) {
            throw new DomainException('Select up to 20 task updates.');
        }
        $ids = [];
        foreach ($input as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw new DomainException('Select valid task updates from your report.');
            }
            $ids[$id] = $id;
        }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    public function options(array $employee, array $session, DateTimeImmutable $now): array
    {
        return $this->updates()->attachable($employee, $this->businessDayStart($session), $this->utc($now));
    }

    public function attach(array $employee, array $session, DateTimeImmutable $now, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $updates = $this->updates();
        $available = $updates->attachable($employee, $this->businessDayStart($session), $this->utc($now), $ids);
        if (count($available) !== count($ids)) {
            throw new DomainException('Some task updates are no longer available for this work report. Refresh and try again.');
        }
        $updates->linkToReport($employee, (int) $session['id'], $ids);
    }

    public function matches(array $employee, int $sessionId, array $ids): bool
    {
        $links = $this->updates()->reportLinks($employee, [$sessionId], (int) $employee['id']);
        return array_map('intval', array_column($links[$sessionId] ?? [], 'id')) === $ids;
    }

    public function forReports(array $scope, array $sessionIds, ?int $employeeId = null, ?array $branches = null): array
    {
        return array_map(static fn (array $rows): array => array_map(static fn (array $row): array => $row + [
            'statusLabel' => WorkPresenter::STATUS[$row['status']],
        ], $rows), $this->updates()->reportLinks($scope, $sessionIds, $employeeId, $branches));
    }

    private function businessDayStart(array $session): string
    {
        return $this->utc(new DateTimeImmutable($session['work_date'], new DateTimeZone($session['timezone'])));
    }

    private function utc(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    private function updates(): WorkTaskUpdateModel
    {
        return new WorkTaskUpdateModel($this->db);
    }
}
