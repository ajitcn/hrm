<?php

namespace App\Modules\Planner\Controllers;

use App\Modules\Access\Services\ModuleActionAccess;
use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\AttendanceRosterModel;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeSchedule;
use App\Modules\Employees\Services\WeeklyOffPattern;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Planner\Models\ShiftRosterModel;
use App\Modules\Planner\Services\ShiftRoster;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class ShiftRosterController extends OrganizationRecordController
{
    public function index(int $company)
    {
        try {
            [$org, $scope, $permissions, $allowed] = $this->authorizeAction($company, 'roster', 'view');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$company/planner/roster";
        $staff = new AttendanceRosterModel();
        $branches = $staff->branches($scope, $allowed);
        $branch = RecordQuery::positiveId($this->request->getGet('branch')) ?? 0;
        $zones = array_column($branches, 'timezone', 'id');
        if ($branch !== 0 && ! isset($zones[$branch])) {
            return $this->denied();
        }
        $requested = $this->request->getGet('date');
        $today = new DateTimeImmutable('today', new DateTimeZone($zones[$branch] ?? $org['timezone']));
        $valid = is_string($requested) && AttendanceDates::validDate($requested) && $requested >= '1000-01-07' && $requested <= '9999-12-25';
        $day = $valid ? new DateTimeImmutable($requested, $today->getTimezone()) : $today;
        $first = $day->modify('monday this week');
        $selected = $day->format('Y-m-d');
        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $first->modify("+$i days");
            $dates[$date->format('Y-m-d')] = $date->format('D d-m-Y');
        }
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $people = $staff->employees($scope, $allowed, $branch, $page);
        $model = new ShiftRosterModel();
        $plans = new EmployeeSchedule(db_connect());
        $employeeModel = new EmployeeModel();
        $overrides = $model->forEmployees($scope, array_column($people, 'id'), array_keys($zones), array_key_first($dates), array_key_last($dates));
        $actor = (int) auth()->id();
        $canUpdate = ModuleActionAccess::allows($permissions, 'roster', 'update');
        $rows = [];
        $editors = [];
        foreach (array_slice($people, 0, 25) as $employee) {
            $id = (int) $employee['id'];
            $localToday = new DateTimeImmutable('today', new DateTimeZone($employee['timezone']));
            $cells = [$employee['branch_name']];
            $regular = $employeeModel->dashboardAssignments($employee);
            foreach (array_keys($dates) as $date) {
                $plan = $plans->onDate($employee, $date) ?? $regular;
                $isOff = WeeklyOffPattern::isOff(
                    $plan['weekly_off']['details'] ?? null, new DateTimeImmutable($date, $localToday->getTimezone()),
                );
                $hasOverride = ($overrides[$id][$employee['branch_id']][$date]['shift_snapshot'] ?? null) !== null;
                $shiftName = $plan['shift']['name'] ?? 'Shift unassigned';
                $cells[] = match (true) {
                    $isOff => ['badge' => 'Weekly off', 'tone' => 'neutral'],
                    $hasOverride => ['badge' => $shiftName, 'tone' => 'info'],
                    default => $shiftName,
                };
            }
            $row = ['name' => $employee['name'], 'cells' => $cells];
            if ($canUpdate && $id > 0 && $selected > $localToday->format('Y-m-d') && (int) $employee['user_id'] !== $actor) {
                $override = $overrides[$id][$employee['branch_id']][$selected] ?? null;
                $editors[] = ['id' => $id, 'name' => $employee['name'], 'revision' => (int) ($override['revision'] ?? 0),
                    'shiftId' => (int) (json_decode($override['shift_snapshot'] ?? 'null', true)['id'] ?? 0)];
                $row['actions'] = [['label' => 'Edit selected day', 'href' => "#roster-$id", 'editor' => true, 'quiet' => true]];
            }
            $rows[] = $row;
        }
        $collection = [
            'key' => 'weekly-shift-roster', 'heading' => $first->format('d-m-Y') . ' to ' . $first->modify('+6 days')->format('d-m-Y'),
            'nameColumn' => 'Employee', 'columns' => ['Branch', ...array_values($dates)], 'rows' => $rows, 'empty' => 'No employees match this roster.',
            'meta' => 'Selected day · ' . $day->format('D d-m-Y'),
            'responsiveRows' => true,
        ];
        $dateLinks = [];
        foreach ($dates as $value => $label) {
            $dateLinks[] = ['label' => $label, 'url' => site_url($path) . '?' . http_build_query(['date' => $value, 'branch' => $branch, 'page' => $page]),
                'selected' => $selected === $value];
        }
        $weekLinks = [];
        foreach (['-7 days' => 'Previous week', '+7 days' => 'Next week'] as $offset => $label) {
            $date = $day->modify($offset)->format('Y-m-d');
            if (AttendanceDates::validDate($date) && $date >= '1000-01-07' && $date <= '9999-12-25') {
                $weekLinks[] = ['label' => $label, 'href' => site_url($path) . '?' . http_build_query(['date' => $date, 'branch' => $branch]), 'quiet' => true];
            }
        }
        return $this->page(compact('org', 'permissions', 'path', 'branches', 'branch', 'selected', 'collection', 'editors', 'dateLinks', 'weekLinks') + [
            'section' => 'roster', 'pageTitle' => 'Shift roster', 'featureView' => 'App\Modules\Planner\Views\shift_roster',
            'shifts' => (new OrganizationReadModel())->shiftOptions($scope),
            'activeFilterCount' => (int) ($branch > 0) + (int) ($selected !== $today->format('Y-m-d')),
            'pager' => ['page' => $page, 'more' => count($people) > 25, 'filters' => ['date' => $selected, 'branch' => $branch]],
        ]);
    }

    public function assign(int $company)
    {
        try {
            [, $scope, , $branches] = $this->authorizeAction($company, 'roster', 'update');
        } catch (DomainException) {
            return $this->denied();
        }
        $form = $this->request->getPost();
        $date = is_string($form['work_date'] ?? null) ? $form['work_date'] : '';
        $query = http_build_query(['date' => $date, 'branch' => RecordQuery::positiveId($form['filter_branch'] ?? null) ?? 0]);
        $path = "organization/$company/planner/roster?$query";
        return $this->recordWrite($path, static function () use ($scope, $branches, $form): void {
            (new ShiftRoster(db_connect()))->assign($scope, $branches, (int) auth()->id(), $form);
        }, 'Shift roster updated.');
    }
}
