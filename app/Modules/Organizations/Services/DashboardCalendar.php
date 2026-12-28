<?php

namespace App\Modules\Organizations\Services;

use App\Modules\Leave\Models\CalendarEventModel;
use App\Modules\Leave\Models\LeaveHolidayModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;

final class DashboardCalendar
{
    public function __construct(private BaseConnection $db)
    {
    }

    /** Branches are keyed by ID and limited to the viewer's selected leave scope. */
    public function upcoming(array $scope, array $branches, int $branch, DateTimeImmutable $today, string $base): ?array
    {
        if ($branches === [] || ($branch !== 0 && ! isset($branches[$branch]))) {
            return null;
        }

        $start = $today->format('Y-m-d');
        $end = $today->modify('+29 days')->format('Y-m-d');
        $path = "$base/leave/holidays";
        $model = new LeaveHolidayModel($this->db);
        // For a single branch, its own holiday replaces a company holiday on the same date.
        $holidays = $branch === 0
            ? $model->calendar($scope, $start, $end, array_keys($branches))
            : $model->forBranch($scope, $branch, $start, $end);
        $events = (new CalendarEventModel($this->db))->calendar($scope, $start, $end, array_keys($branches));
        $entries = [];
        foreach (['Holiday' => $holidays, 'Event' => $events] as $kind => $rows) {
            foreach ($rows as $row) {
                $id = (int) ($row['branch_key'] ?? $row['branch_id'] ?? 0);
                $date = $row['work_date'] ?? $row['event_date'];
                $day = new DateTimeImmutable($date, $today->getTimezone());
                $entries[] = [
                    'name' => $row['name'], 'type' => $kind, 'date' => $date,
                    'month' => $day->format('M'), 'day' => $day->format('j'),
                    'weekday' => $date === $start ? 'Today' : $day->format('D'),
                    'scope' => $id === 0 ? 'Company-wide' : $branches[$id]['name'],
                    'url' => $path . '?' . http_build_query([
                        'year' => $day->format('Y'), 'month' => $day->format('n'), 'scope' => $id,
                    ]),
                ];
            }
        }
        usort($entries, static fn (array $a, array $b): int =>
            [$a['date'], $a['name'], $a['scope']] <=> [$b['date'], $b['name'], $b['scope']]);

        return [
            'rows' => $entries, 'count' => count($entries),
            'url' => $path . '?' . http_build_query(['year' => $today->format('Y'), 'month' => $today->format('n')]),
        ];
    }
}
