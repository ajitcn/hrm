<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceMonthModel;
use App\Modules\Attendance\Models\AttendanceRegisterModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Leave\Models\LeaveHolidayModel;
use App\Modules\Leave\Services\LeaveSchedule;
use App\Modules\Planner\Models\ShiftRosterModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use Generator;

final class AttendanceRegister
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function rows(array $scope, array $branches, array $period, DateTimeImmutable $now, ?int $owner = null): Generator
    {
        if ($branches === []) {
            return;
        }
        $start = new DateTimeImmutable($period['from'], new DateTimeZone('UTC'));
        $end = new DateTimeImmutable($period['to'], new DateTimeZone('UTC'));
        $first = $start->modify('-1 day')->format('Y-m-d');
        $last = $end->modify('+1 day')->format('Y-m-d');
        $branchIds = array_keys($branches);
        $days = [];
        for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
            $days[] = $date->format('Y-m-d');
        }
        $model = new AttendanceRegisterModel($this->db);
        $arrivalPolicy = new AttendanceArrivalPolicy($this->db);
        $holidays = [];
        foreach ((new LeaveHolidayModel($this->db))->calendar($scope, $first, $last, $branchIds) as $holiday) {
            $holidays[$holiday['branch_key']][$holiday['work_date']] = $holiday;
        }
        $after = 0;
        do {
            $employees = $model->employees($scope, $after, $owner, $branchIds, $first, $last);
            if ($employees === []) {
                break;
            }
            $ids = array_column($employees, 'id');
            $after = (int) end($ids);
            $events = $this->groupPeople($model->placements($scope, $ids));
            $contracts = null;
            $schedules = $this->groupPeople($model->schedules($scope, $ids, $last));
            $rosters = (new ShiftRosterModel($this->db))->forEmployees($scope, $ids, $branchIds, $first, $last);
            $floating = $this->byEmployeeBranchDate($model->floatingHolidays($scope, $ids, $branchIds, $first, $last));
            $remote = $this->byEmployeeBranchDate($model->remoteDays($scope, $ids, $branchIds, $first, $last));
            $evidence = $this->evidence($scope, $branchIds, $first, $end->modify('+2 days')->format('Y-m-d'), $ids);
            foreach ($employees as $employee) {
                $id = (int) $employee['id'];
                $placements = $this->timeline($employee, $events[$id] ?? [], [$first, ...$days, $last]);
                $plans = $this->plans($schedules[$id] ?? [], [$first, ...$days, $last]);
                $current = null;
                foreach ($owner === null ? $days : array_reverse($days) as $day) {
                    $recorded = array_keys($evidence[$id]['branches'][$day] ?? []);
                    $placement = $placements[$day];
                    if ($placement['active'] && isset($branches[$placement['branch']])) {
                        $recorded[] = $placement['branch'];
                    }
                    foreach (array_unique($recorded) as $branch) {
                        $location = $branches[$branch];
                        $localDay = new DateTimeImmutable($day, new DateTimeZone($location['timezone']));
                        $before = $localDay->modify('-1 day')->format('Y-m-d');
                        $next = $localDay->modify('+1 day')->format('Y-m-d');
                        $plan = $plans[$day] ?? [];
                        $previous = $placements[$before]['branch'] === (int) $branch || isset($evidence[$id]['branches'][$before][$branch])
                            ? ($plans[$before] ?? null) : null;
                        $override = $rosters[$id][$branch][$day]['shift_snapshot'] ?? null;
                        $priorOverride = $rosters[$id][$branch][$before]['shift_snapshot'] ?? null;
                        if ($plan === [] && (int) $employee['branch_id'] === (int) $branch
                            && $day >= $now->setTimezone($localDay->getTimezone())->format('Y-m-d')) {
                            $current ??= (new EmployeeModel($this->db))->dashboardAssignments($scope + $employee);
                            $plan = $current;
                        }
                        if ($override !== null) {
                            $plan['shift'] = json_decode($override, true, flags: JSON_THROW_ON_ERROR);
                        }
                        if ($priorOverride !== null) {
                            $previous['shift'] = json_decode($priorOverride, true, flags: JSON_THROW_ON_ERROR);
                        }
                        $branchFacts = $evidence[$id]['days'][$branch] ?? [];
                        $facts = $branchFacts[$day] ?? [];
                        $sessions = [...($facts['sessions'] ?? []), ...($branchFacts[$next]['sessions'] ?? [])];
                        usort($sessions, static fn (array $a, array $b): int => strcmp($a['in_utc'], $b['in_utc']));
                        $daily = AttendanceDayStatus::classify($localDay, $now, [
                            'assignments' => $plan, 'previousPlan' => $previous, 'holidays' => ($holidays[$branch] ?? [])
                                + ($holidays[0] ?? []) + ($floating[$id][$branch] ?? []),
                            'leave' => $facts['leave'] ?? null, 'previousLeave' => $branchFacts[$before]['leave'] ?? null,
                            'remote' => $remote[$id][$branch][$day] ?? null, 'emergencyDue' => $facts['emergency'] ?? null,
                            'records' => ['sessions' => $sessions, 'pending' => isset($facts['pending']) ? [$day => true] : []],
                            'startKnown' => $placement['known'],
                            'eligible' => $placement['active'] && $placement['branch'] === (int) $branch,
                            'grace' => fn (): int => $arrivalPolicy->graceMinutes($scope, (int) $branch, $day),
                            'defaultShift' => fn (): ?array => $arrivalPolicy->defaultShift($scope, (int) $branch, $day),
                        ]);
                        if (($placement['branch'] !== (int) $branch || ! $placement['active']) && $daily['sessions'] === []
                            && ! isset($facts['leave']) && ! isset($facts['pending'])
                            && ! isset($facts['emergency'])) {
                            continue;
                        }
                        $daily['minimumHours'] = $daily['hoursEligible'] ? $arrivalPolicy->minimumHours($scope, (int) $branch, $day) : null;
                        if (($daily['minimumHours']['mode'] ?? null) === 'contract') {
                            $contracts ??= $this->groupPeople((new EmployeeHistoryModel($this->db))->contractChanges($scope, $ids, $period['from']));
                            $daily['minimumHours'] = ContractWorkday::resolve(
                                $daily['minimumHours'], ContractWorkday::weekly($employee, $contracts[$id] ?? [], $day),
                                $plan['weekly_off']['details'] ?? null, $localDay,
                            );
                        }
                        $daily['asOf'] = $now->getTimestamp();
                        yield $this->row($employee, $location, $localDay, $daily, $evidence[$id]['breaks'] ?? []);
                    }
                }
            }
        } while (count($employees) === AttendanceRegisterModel::BATCH_SIZE);
    }

    private function timeline(array $employee, array $events, array $days): array
    {
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        $start = $profile['start_date'] ?? '';
        $start = is_string($start) && AttendanceDates::validDate($start) ? $start : null;
        $branch = (int) $employee['branch_id'];
        $active = (bool) $employee['active'];
        $changes = [];
        $firstAssignment = true;
        $firstLifecycle = true;
        // The earliest recorded transfer preserves the preceding branch. An initial placement starts on its own effective date.
        foreach ($events as $event) {
            $date = $event['effective_date'];
            if ($event['kind'] === 'assignment') {
                $change = (json_decode($event['details'], true) ?: [])['branch_id'] ?? null;
                if ($change === null) {
                    continue;
                }
                if ($firstAssignment) {
                    $branch = (int) ($change['from'] ?? 0);
                    $firstAssignment = false;
                }
                $changes[$date]['branch'] = (int) ($change['to'] ?? 0);
                continue;
            }
            $next = in_array($event['kind'], ['reactivated', 'rehired'], true);
            if ($firstLifecycle) {
                $active = ! $next;
                $firstLifecycle = false;
            }
            $changes[$date]['active'] = $next;
        }
        $placement = [];
        $dates = array_keys($changes);
        $index = 0;
        $known = $start !== null;
        foreach ($days as $day) {
            while (isset($dates[$index]) && $dates[$index] <= $day) {
                $change = $changes[$dates[$index++]];
                $branch = $change['branch'] ?? $branch;
                $active = $change['active'] ?? $active;
                $known = true;
            }
            $placement[$day] = [
                'branch' => $branch, 'active' => $active && $branch !== 0 && ($start === null || $day >= $start), 'known' => $known,
            ];
        }
        return $placement;
    }

    private function plans(array $schedules, array $days): array
    {
        $plans = [];
        $current = null;
        $index = 0;
        foreach ($days as $day) {
            while (isset($schedules[$index]) && $schedules[$index]['effective_date'] <= $day) {
                $current = json_decode($schedules[$index++]['assignments'], true, flags: JSON_THROW_ON_ERROR);
            }
            $plans[$day] = $current;
        }
        return $plans;
    }

    private function evidence(array $scope, array $branches, string $first, string $until, array $ids): array
    {
        $evidence = [];
        foreach ((new AttendanceMonthModel($this->db))->facts($scope, $branches, $first, $until, false, $ids) as $fact) {
            ['employee_id' => $id, 'branch_id' => $branch, 'work_date' => $day, 'kind' => $kind,
                'ref_id' => $ref, 'started' => $in, 'ended' => $out, 'detail' => $detail] = $fact;
            $evidence[$id]['branches'][$day][$branch] = true;
            $bucket = &$evidence[$id]['days'][$branch][$day];
            match (true) {
                $kind === 'break' => $evidence[$id]['breaks'][$detail][] = ['start_utc' => $in, 'end_utc' => $out],
                $kind === 'leave' => $bucket['leave'] = ['portion' => $detail],
                $kind === 'emergency' && $out === null => $bucket['emergency'] = min($bucket['emergency'] ?? $detail, $detail),
                $kind === 'correction' && $detail === 'pending' => $bucket['pending'] = true,
                $kind === 'session' || $kind === 'correction' => $bucket['sessions'][] = [
                    'id' => $kind === 'session' ? (int) $ref : null, 'work_date' => $day, 'in_utc' => $in, 'out_utc' => $out,
                    'corrected' => $kind === 'correction' || (int) $detail > 0, 'timezone' => $fact['time_zone'],
                ],
                default => null,
            };
            unset($bucket);
        }
        return $evidence;
    }

    private function row(array $employee, array $branch, DateTimeImmutable $day, array $facts, array $breaks): array
    {
        $sessions = $facts['sessions'];
        $end = $sessions === [] || in_array(null, array_column($sessions, 'out_utc'), true) ? null : max(array_column($sessions, 'out_utc'));
        $endSession = $end === null ? null : array_column($sessions, null, 'out_utc')[$end];
        $date = $day->format('Y-m-d');
        $zone = $day->getTimezone()->getName();
        $firstIn = $this->punchTime($sessions[0]['in_utc'] ?? null, $sessions[0]['timezone'] ?? $zone);
        $lastOut = $this->punchTime($end, $endSession['timezone'] ?? $zone);
        $corrected = in_array(true, array_column($sessions, 'corrected'), true);
        $flags = [];
        foreach ([
            'Late arrival' => $facts['late'], 'Early departure' => $facts['earlyDeparture'],
            'Approved correction' => $corrected,
        ] as $label => $include) {
            if ($include) {
                $flags[] = $label;
            }
        }
        $leave = AttendanceLeaveDays::PORTIONS[$facts['leave']['portion'] ?? ''] ?? null;
        $remote = LeaveSchedule::PORTIONS[$facts['remotePortion'] ?? ''] ?? null;
        $open = $sessions !== [] && $end === null;
        $minutes = AttendanceRecords::netMinutesForDay($facts, $breaks);
        $facts = WorkingHoursPolicy::apply($facts, $facts['minimumHours'], $minutes, $facts['asOf']);
        $unresolved = $sessions !== [] && ! $open && $minutes === null
            && $facts['label'] !== 'Correction pending' && $facts['emergencyReport'] === null;
        $review = match (true) {
            $facts['hoursIssue'] !== null => $facts['hoursIssue'],
            $facts['label'] === 'Correction pending' => 'Correction pending',
            $facts['label'] === 'Missing checkout' => 'Missing checkout',
            $facts['emergencyReport'] !== null => $facts['emergencyReport'],
            $unresolved => 'Unresolved work interval or break',
            in_array($facts['label'], ['Schedule unavailable', 'Half-day leave · schedule unavailable'], true) => 'Schedule unavailable',
            default => null,
        };
        return [
            'employeeId' => (int) $employee['id'], 'name' => $employee['name'], 'number' => $employee['number'] ?? '',
            'branch' => $branch['name'], 'branchId' => (int) $branch['id'],
            'date' => $date, 'status' => $facts['label'],
            'sessionId' => count($sessions) === 1 ? $sessions[0]['id'] : null,
            'shift' => $facts['shiftName'],
            'firstIn' => $firstIn?->format('d-m-Y, g:i a T'), 'lastOut' => $lastOut?->format('d-m-Y, g:i a T'),
            'calendarIn' => $this->calendarPunch($firstIn, $date), 'calendarOut' => $this->calendarPunch($lastOut, $date),
            'corrected' => $corrected,
            'minutes' => $minutes, 'review' => $review, 'open' => $open,
            'worked' => $sessions !== [] && ! in_array($facts['label'], ['Absent', 'Half-day', 'Work in progress', 'Needs verification'], true),
            'absenceUnits' => $facts['absenceUnits'], 'late' => $facts['late'],
            'hoursComparison' => $facts['hoursComparison'], 'hoursIssue' => $facts['hoursIssue'],
            'early' => $facts['earlyDeparture'], 'leave' => $leave !== null,
            'leavePortion' => $facts['leave']['portion'] ?? null,
            'remotePortion' => $facts['remotePortion'],
            'holiday' => $facts['holiday'] !== null,
            'presetWeeklyOff' => $facts['presetWeeklyOff'],
            'details' => implode(' · ', array_filter([
                $leave === null ? null : "Leave $leave", $facts['holiday'], $remote === null ? null : "WFH $remote",
                $facts['emergencyReport'], $unresolved ? $review : null, ContractWorkday::summary($facts['hoursComparison']), ...$flags,
            ])),
        ];
    }

    private function punchTime(?string $instant, string $timezone): ?DateTimeImmutable
    {
        return $instant === null ? null : (new DateTimeImmutable($instant))->setTimezone(new DateTimeZone($timezone));
    }

    private function calendarPunch(?DateTimeImmutable $instant, string $date): ?string
    {
        if ($instant === null) {
            return null;
        }
        return $instant->format($instant->format('Y-m-d') === $date ? 'g:i a' : 'd-m-Y, g:i a');
    }

    private function groupPeople(array $rows): array
    {
        $people = [];
        foreach ($rows as $row) {
            $people[$row['employee_id']][] = $row;
        }
        return $people;
    }

    private function byEmployeeBranchDate(array $rows): array
    {
        $dates = [];
        foreach ($rows as $row) {
            $dates[$row['employee_id']][$row['branch_id']][$row['work_date']] = $row;
        }
        return $dates;
    }
}
