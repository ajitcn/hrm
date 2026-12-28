<?php

namespace App\Modules\Attendance\Services;

use DateTimeImmutable;
use DateTimeZone;

final class AttendanceRegisterCalendar
{
    private const STATUS_LINKS = ['worked', 'half', 'absent', 'leave', 'review'];

    public function months(AttendanceRegisterSummary $summary, string $path, array $period, array $scopeFilters, string $today): array
    {
        $zone = new DateTimeZone('UTC');
        $month = (new DateTimeImmutable($period['from'], $zone))->modify('first day of this month');
        $last = new DateTimeImmutable($period['to'], $zone);
        $months = [];
        for (; $month <= $last; $month = $month->modify('+1 month')) {
            $days = array_fill(0, (int) $month->format('N') - 1, null);
            $next = $month->modify('+1 month');
            for ($day = $month; $day < $next; $day = $day->modify('+1 day')) {
                $iso = $day->format('Y-m-d');
                if ($iso < $period['from'] || $iso > $period['to']) {
                    $days[] = null;
                    continue;
                }
                $facts = $summary->day($iso);
                $dateLabel = $day->format('D, d-m-Y');
                $recordFilters = ['from' => $iso, 'to' => $iso] + $scopeFilters;
                foreach ($facts['tags'] as &$tag) {
                    $status = $tag['status'];
                    if (in_array($status, self::STATUS_LINKS, true)) {
                        $tag['href'] = site_url($path) . '?' . http_build_query($recordFilters + ['status' => $status]);
                        $tag['ariaLabel'] = $tag['badge'] . ' on ' . $dateLabel;
                    }
                }
                unset($tag);
                $days[] = $facts + [
                    'date' => $iso, 'label' => $dateLabel, 'number' => $day->format('j'),
                    'today' => $today === $iso,
                    'href' => $facts['records'] === 0 ? null : site_url($path) . '?' . http_build_query(
                        $recordFilters,
                    ),
                ];
            }
            $months[] = [
                'heading' => $month->format('F Y'),
                'weeks' => array_chunk(array_pad($days, (int) ceil(count($days) / 7) * 7, null), 7),
            ];
        }
        return $months;
    }
}
