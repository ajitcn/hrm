<?php

namespace App\Modules\Organizations\Services;

use DateTimeImmutable;

/** Presentation data for the authorized daily counts and department totals. */
final class DashboardCharts
{
    public function trend(
        string $kind,
        array $counts,
        DateTimeImmutable $start,
        DateTimeImmutable $end,
        string $base,
        int $branch,
    ): array {
        $attendance = $kind === 'attendance';
        $days = (int) $start->diff($end)->days + 1;
        $prior = $start->modify("-{$days} days");
        $from = $start->format('Y-m-d');
        $to = $end->format('Y-m-d');
        $daily = "$base/attendance/daily";
        $report = "$base/reports?" . http_build_query(['report' => 'leave', 'branch' => $branch]);
        $unit = $attendance ? 'people with a Tap In' : 'people with approved leave';

        // Use one scale across both periods, including calendar dates with no activity.
        $highest = max([0, ...array_values($counts)]);
        $interval = max(1, (int) ceil($highest / 4));
        $ceiling = $interval * 4;
        $ticks = [$ceiling, $interval * 3, $interval * 2, $interval, 0];
        $spacing = (int) ceil($days / 6);
        $rows = [];
        $points = [];
        $previousPoints = [];
        for ($offset = 0; $offset < $days; ++$offset) {
            $day = $start->modify("+{$offset} days");
            $comparison = $prior->modify("+{$offset} days");
            $date = $day->format('Y-m-d');
            $value = $counts[$date] ?? 0;
            $previous = $counts[$comparison->format('Y-m-d')] ?? 0;
            $height = $value * 100 / $ceiling;
            $previousHeight = $previous * 100 / $ceiling;
            $x = ($offset + 0.5) * 100 / $days;
            $points[] = sprintf('%.3F,%.3F', $x, 100 - $height);
            $previousPoints[] = sprintf('%.3F,%.3F', $x, 100 - $previousHeight);
            $rows[] = [
                'date' => $day->format('D, d-m-Y'), 'short' => $day->format('d-m-Y'),
                'previousDate' => $comparison->format('D, d-m-Y'), 'previousShort' => $comparison->format('d-m-Y'),
                'showTick' => ($offset % $spacing === 0 && $offset < $days - $spacing) || $offset === $days - 1,
                'value' => $value, 'height' => $height, 'previous' => $previous, 'previousHeight' => $previousHeight,
                'label' => $day->format('d-m-Y') . " · $value $unit, " . $comparison->format('d-m-Y') . " · $previous",
                'href' => $attendance ? "$daily?" . http_build_query(['branch' => $branch, 'date' => $date])
                    : $report . '&' . http_build_query(['from' => $date, 'to' => $date]),
            ];
        }

        $values = array_column($rows, 'value');
        $total = array_sum($values);
        $previousTotal = array_sum(array_column($rows, 'previous'));
        $peak = max($values);
        return compact('rows', 'ticks', 'days', 'peak', 'kind', 'total', 'previousTotal') + [
            'title' => $attendance ? 'Attendance trend' : 'Approved leave trend',
            'unit' => $attendance ? 'People with a Tap In' : 'People on full or partial leave',
            'action' => $attendance ? 'Daily attendance' : 'Leave report',
            'href' => $attendance ? "$daily?" . http_build_query(['branch' => $branch, 'date' => $to])
                : $report . '&' . http_build_query(compact('from', 'to')),
            'range' => $start->format('d-m-Y') . ' – ' . $end->format('d-m-Y'),
            'priorRange' => $prior->format('d-m-Y') . ' – ' . $start->modify('-1 day')->format('d-m-Y'),
            'points' => implode(' ', $points), 'previousPoints' => implode(' ', $previousPoints),
            'area' => sprintf('%.3F,100 %s %.3F,100', 50 / $days, implode(' ', $points), 100 - 50 / $days),
            'average' => $this->average($total, $days),
            'previousAverage' => $this->average($previousTotal, $days),
            'activeDays' => count(array_filter($values)),
            'change' => $previousTotal === 0 ? null : sprintf('%+.1f%%', ($total - $previousTotal) * 100 / $previousTotal),
        ];
    }

    private function average(int $total, int $days): string
    {
        $average = $total / $days;

        return number_format($average, $average > 0 && $average < 0.1 ? 2 : 1);
    }

    public function workforce(array $departments, string $base, int $branch): array
    {
        $total = array_sum(array_column($departments, 'people'));
        $rows = [];
        $segments = [];
        $running = 0;
        foreach ($departments as $index => $department) {
            $count = (int) $department['people'];
            $filters = array_filter(['branch' => $branch, 'department' => $department['id']]);
            $color = 'var(--slice-' . ($index % 8) . ')';
            $start = $running * 100 / max(1, $total);
            $running += $count;
            $end = $running * 100 / max(1, $total);
            $segments[] = sprintf('%s %.4F%% %.4F%%', $color, $start, $end);
            $rows[] = [
                'name' => $department['name'] ?? 'Unassigned', 'count' => $count,
                'share' => number_format($end - $start, 1) . '%', 'color' => $color,
                'href' => $department['id'] === null ? null : "$base/employees?" . http_build_query($filters),
            ];
        }

        return compact('rows', 'total') + [
            'segments' => implode(', ', $segments),
            'href' => "$base/employees" . ($branch > 0 ? "?branch=$branch" : ''),
        ];
    }
}
