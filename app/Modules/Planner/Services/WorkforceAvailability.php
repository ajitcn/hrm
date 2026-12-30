<?php

namespace App\Modules\Planner\Services;

use App\Modules\Employees\Services\WeeklyOffPattern;
use DateTimeImmutable;
use DateTimeZone;

final class WorkforceAvailability
{
    private const EMPTY_TEAM = ['staff' => 0, 'scheduled' => 0, 'available' => 0, 'gap' => 0, 'unassigned' => 0];

    public static function period(string $date, string $view): array
    {
        $chosen = new DateTimeImmutable($date, new DateTimeZone('UTC'));
        $first = $chosen->modify($view === 'month' ? 'first day of this month' : 'monday this week');
        $last = $first->modify($view === 'month' ? 'last day of this month' : '+6 days');
        $days = [];
        for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = $day;
        }

        return [
            'view' => $view, 'days' => $days, 'from' => array_key_first($days), 'to' => array_key_last($days),
            'label' => $view === 'month' ? $first->format('F Y') : $first->format('d-m-Y') . ' – ' . $last->format('d-m-Y'),
        ];
    }

    public function build(array $data, string $department, iterable $register, array $duties): array
    {
        $period = $data['period'];
        $selected = $data['plannerDate'];
        $staff = [];
        $departments = [];
        foreach ($data['plannerEmployees'] as $employee) {
            $key = $employee['departmentKey'];
            $departments[$key] = $employee['department'];
            if ($department === '' || $department === $key) {
                $staff[$employee['id']] = $employee;
            }
        }
        natcasesort($departments);
        $facts = [];
        $fields = array_flip(['holiday', 'leavePortion', 'remotePortion', 'status', 'firstIn', 'late']);
        foreach ($register as $row) {
            $id = $row['employeeId'];
            // A register can include historical placements and work at another branch.
            if (isset($staff[$id]) && (int) $staff[$id]['branch_id'] === $row['branchId']) {
                $facts[$id][$row['date']] = array_intersect_key($row, $fields);
            }
        }
        foreach ($duties as $duty) {
            if (! isset($staff[$duty['employee_id']])) {
                continue;
            }
            foreach ($period['days'] as $date => $day) {
                if ($date >= $duty['starts_on'] && $date <= $duty['ends_on']) {
                    $facts[$duty['employee_id']][$date]['duty'] = true;
                }
            }
        }

        $calendar = $groups = $people = [];
        foreach ($period['days'] as $date => $day) {
            $calendar[$date] = self::EMPTY_TEAM;
            foreach ($staff as $id => $employee) {
                if ($employee['start'] > $date) {
                    continue;
                }
                $plan = $employee['plans'][$date];
                $state = $this->state($plan, $day, $facts[$id][$date] ?? []);
                $this->count($calendar[$date], $state);
                if ($date !== $selected) {
                    continue;
                }
                foreach (['branch' => $employee['branch_id'], 'department' => $employee['departmentKey']] as $type => $key) {
                    $groups[$type][$key] ??= self::EMPTY_TEAM + ['name' => $employee[$type]];
                    $this->count($groups[$type][$key], $state);
                }
                $people[] = $state + [
                    'name' => $employee['name'], 'branch' => $employee['branch'],
                    'department' => $employee['department'], 'shift' => $plan['shift'] ?? null,
                ];
            }
        }

        return compact('calendar', 'groups', 'people', 'departments', 'department');
    }

    private function state(array $plan, DateTimeImmutable $day, array $facts): array
    {
        $off = WeeklyOffPattern::isOff($plan['weekly_off']['details'] ?? null, $day);
        $base = match (true) {
            ! empty($facts['holiday']) => 'holiday',
            $off => 'off',
            ! isset($plan['shift']) => 'unassigned',
            default => 'scheduled',
        };
        $tags = [$base];
        $leave = $facts['leavePortion'] ?? null;
        $remote = $facts['remotePortion'] ?? null;
        $status = $facts['status'] ?? '';
        $away = [];
        // Union the two half-day blocks so overlapping reasons never subtract the same time twice.
        foreach (['leave' => $leave, 'remote' => $remote, 'duty' => ! empty($facts['duty']) ? 'full' : null] as $tag => $portion) {
            if ($portion === null) {
                continue;
            }
            $tags[] = $tag;
            if ($portion === 'full') {
                $away = ['first_half' => true, 'second_half' => true];
            } else {
                $away[$portion] = true;
            }
        }
        if ($status === 'Absent') {
            $tags[] = 'absent';
        } elseif ($status === 'Half-day') {
            $tags[] = 'half';
        }
        if (! empty($facts['firstIn'])) {
            $tags[] = 'present';
        }
        if (! empty($facts['late'])) {
            $tags[] = 'late';
        }

        $loss = max(count($away) / 2, match ($status) {
            'Absent' => 1, 'Half-day' => 0.5, default => 0,
        });
        $gap = $base === 'scheduled' ? min(1, $loss) : 0;
        if ($gap > 0) {
            $tags[] = 'gap';
        }

        return compact('base', 'tags', 'gap');
    }

    private function count(array &$team, array $state): void
    {
        $team['staff']++;
        if ($state['base'] === 'scheduled') {
            $team['scheduled']++;
            $team['gap'] += $state['gap'];
            $team['available'] += 1 - $state['gap'];
        } elseif ($state['base'] === 'unassigned') {
            $team['unassigned']++;
        }
    }
}
