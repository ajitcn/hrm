<?php

namespace App\Modules\Attendance\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\AttendanceMonthModel;
use App\Modules\Attendance\Services\AttendanceRegister;
use App\Modules\Attendance\Services\AttendanceRegisterPresenter;
use App\Modules\Attendance\Services\AttendanceRegisterSummary;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Reports\Services\ExcelReport;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

abstract class AttendanceRegisterPage extends OrganizationRecordController
{
    protected function showRegister(
        array $scope, ?array $allowedBranches, string $timezone, string $path, bool $download,
        ?int $owner = null, ?array $org = null, array $permissions = [],
    ) {
        $db = db_connect();
        $branches = array_column((new AttendanceMonthModel($db))->branches($scope, $allowedBranches), null, 'id');
        $requested = $this->request->getGet('branch');
        $branch = RecordQuery::positiveId($requested);
        if ($requested !== null && $requested !== '' && ($branch === null || ! isset($branches[$branch]))) {
            return $this->denied();
        }
        $team = $owner === null;
        $requestedEmployee = $team ? $this->request->getGet('employee') : null;
        $employee = RecordQuery::positiveId($requestedEmployee);
        if ($requestedEmployee !== null && $requestedEmployee !== '' && $employee === null) {
            return $this->denied();
        }
        $now = new DateTimeImmutable();
        $presenter = new AttendanceRegisterPresenter();
        $zone = $branches[$branch]['timezone'] ?? $timezone;
        $defaults = $presenter->defaults($now, $zone);
        $today = $now->setTimezone(new DateTimeZone($zone))->format('Y-m-d');
        $calendar = $this->request->getGet('view') === 'calendar';
        $grid = $team && $this->request->getGet('view') === 'grid';
        $selection = $this->request->getGet('status');
        $status = ! $calendar && is_string($selection) && isset(AttendanceRegisterSummary::FILTERS[$selection]) ? $selection : '';
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $error = null;
        try {
            $period = $presenter->period($this->request->getGet(), $defaults);
            $rows = (new AttendanceRegister($db))->rows(
                $scope, $branch === null ? $branches : [$branch => $branches[$branch]], $period, $now, $owner,
            );
            if ($download) {
                $file = ($team ? 'attendance-register-' : 'attendance-history-') . $period['from'] . '_to_' . $period['to'] . '.xlsx';
                $workbook = (new ExcelReport())->render($presenter->excelColumns($team), $presenter->excelRows($rows, $team, $status, $employee));
                $criteria = $period + ($status === '' ? [] : ['status' => $status]) + ($employee === null ? [] : ['employee' => $employee]);
                (new Administration($db))->record((int) auth()->id(), $team ? 'attendance_register.exported' : 'attendance_history.exported',
                    $owner ?? (int) $scope['company_id'], $scope + ['branch_id' => $branch], null, $criteria);
                return $this->response->download($file, $workbook, true)->setHeader('Cache-Control', 'private, no-store');
            }
        } catch (DomainException $exception) {
            if ($download) {
                return $this->response->setStatusCode(422)->setHeader('Cache-Control', 'no-store')->setBody(esc($exception->getMessage()));
            }
            $error = $exception->getMessage();
            $period = $defaults;
            $rows = [];
        }

        $attendancePath = $team ? "organization/{$scope['company_id']}/attendance" : 'my-attendance';
        $data = $presenter->directory(
            $rows, $path, $period, $defaults, $branches, $branch, $page, $team, $error, $calendar, $status, $today, $employee, $grid,
        );
        if ($team) {
            $data['tabs'][0]['current'] = ! $calendar && ! $grid;
            $data['tabs'][] = ['label' => 'Monthly grid', 'current' => $grid,
                'href' => site_url($path) . '?' . http_build_query(['view' => 'grid'] + $data['filters'])];
            if ($grid) {
                $data['matrix'] = (new \App\Modules\Attendance\Services\AttendanceMatrix($db))->prepare(
                    $data['gridRows'], $period, $org, $scope, $allowedBranches, (int) auth()->id());
                $data['pager']['more'] = $data['gridMore'];
                $data['pager']['filters']['view'] = 'grid';
            }
        }
        $data['verificationLinks'] = [['label' => 'Attendance corrections', 'href' => site_url("$attendancePath/corrections"), 'quiet' => true]];
        if ($team) {
            $data['verificationLinks'][] = [
                'label' => 'Employee verification', 'href' => site_url("$attendancePath/verification") . '?' . http_build_query(
                    ['month' => substr($period['from'], 0, 7)] + ($branch === null ? [] : ['branch' => $branch]),
                ), 'quiet' => true,
            ];
        }
        if ($team && $branches !== []) {
            $data['verificationLinks'][] = [
                'label' => 'Month-end review', 'href' => site_url("$attendancePath/month-end") . '?' . http_build_query(
                    ['month' => substr($period['from'], 0, 7)] + ($branch === null ? [] : ['branch' => $branch]),
                ), 'quiet' => true,
            ];
        }
        $view = 'App\Modules\Attendance\Views\attendance_register';
        if (! $team) {
            return $this->selfRecordPage('components/self_record_page', [
                'title' => 'My attendance history', 'feature' => $view, 'featureData' => $data, 'primaryRecordAction' => $data['export'],
            ]);
        }
        return $this->page($data + compact('org', 'permissions') + [
            'section' => 'attendance', 'navigationKey' => 'attendance-register', 'pageTitle' => 'Attendance register',
            'featureView' => $view, 'primaryRecordAction' => $data['export'],
        ]);
    }
}
