<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceMonthReview;
use App\Modules\Payroll\Models\PayrollAttendanceEventModel;
use App\Modules\Payroll\Models\PayrollAttendanceLineModel;
use App\Modules\Payroll\Models\PayrollAttendanceSheetModel;
use App\Modules\Payroll\Services\PayrollAttendancePresenter;
use App\Modules\Payroll\Services\PayrollAttendanceReconciliation;
use App\Modules\Payroll\Services\PayrollRunNavigation;
use App\Modules\Payroll\Services\PayrollWeeklyOff;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DomainException;

final class PayrollAttendanceLineController extends PayrollOrganizationController
{
    public function index(int $companyId, int $draftId, string $key)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $candidate = rawurldecode($key);
        $db = db_connect();
        $service = new PayrollAttendanceReconciliation($db);
        $sheets = new PayrollAttendanceSheetModel($db);
        try {
            [, $snapshot] = $service->draft($scope, $draftId);
            $sheet = $sheets->forDraft($scope, $draftId);
            $person = $snapshot['people'][$candidate] ?? null;
            if ($sheet === null || $person === null) {
                throw new DomainException('Reconciliation line unavailable.');
            }
        } catch (DomainException $error) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody($error->getMessage());
        }
        $model = new PayrollAttendanceLineModel($db);
        $version = RecordQuery::positiveId($this->request->getGet('version'));
        $actions = [];
        if ($version !== null) {
            $record = (new PayrollAttendanceEventModel($db))->lockedVersion($scope, (int) $sheet['id'], $version);
            $frozen = $record === null ? [] : json_decode($record['payload'], true, flags: JSON_THROW_ON_ERROR);
            $latest = $frozen['lines'][$candidate] ?? null;
            if ($latest === null) {
                return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Attendance lock line unavailable.');
            }
            $latest['state'] = 'approved';
            $history = [];
        } else {
            $latest = $model->latest($scope, $sheet, $candidate);
            $history = $model->history($scope, $sheet, $candidate);
            if ($sheet['active_slot'] === null && ! $sheets->hasFiledPayslip($scope, $snapshot['month'])) {
                $actions = $service->lineActions(
                    $latest, (int) auth()->id(), in_array(PayrollAttendanceReconciliation::REVIEW, $permissions, true),
                    $service->subjectAccount($scope, $person),
                );
            }
        }
        $offDays = $hours = $issues = [];
        if ($version !== null) {
            $hours = $latest['hourRules'] ?? [];
        } elseif ($sheet['active_slot'] !== null) {
            $lock = (new PayrollAttendanceEventModel($db))->lockedVersion($scope, (int) $sheet['id'], (int) $sheet['version']);
            $hours = json_decode($lock['payload'] ?? '{}', true, flags: JSON_THROW_ON_ERROR)['lines'][$candidate]['hourRules'] ?? [];
        } elseif (! $person['draft']) {
            $month = AttendanceMonthReview::start(substr($snapshot['month'], 0, 7), $snapshot['timezone']);
            $employee = (int) $person['id'];
            $calendar = (new PayrollWeeklyOff($db))->calendar($scope, $month, new DateTimeImmutable(), $employee, $sheet);
            $offDays = $calendar['off'][$employee] ?? [];
            $hours = $calendar['hours'][$employee] ?? [];
            $issues = $calendar['issues'][$employee] ?? [];
        }
        $line = (new PayrollAttendancePresenter($companyId, $draftId))->line(
            $candidate, $person, $snapshot, $sheet, $latest, $history, $actions, $version, $offDays, $hours, $issues,
        );
        return $this->page(compact('org', 'permissions', 'line') + [
            'section' => 'payroll-attendance', 'navigationKey' => 'payroll-preparation', 'pageTitle' => $line['name'],
            'pageDescription' => 'Payroll attendance reconciliation · ' . $line['month'],
            'payrollMenuMonth' => substr($snapshot['month'], 0, 7),
            'runNavigation' => PayrollRunNavigation::forDraft($companyId, $draftId, $snapshot['month'], 'attendance', [
                'attendance' => site_url("organization/$companyId/payroll/drafts/$draftId/attendance")
                    . ($version === null ? '' : '?version=' . $version),
            ]),
            'featureView' => 'App\Modules\Payroll\Views\payroll_attendance_line', 'primaryRecordAction' => $line['primary'],
        ]);
    }

    public function change(int $companyId, int $draftId, string $key)
    {
        try {
            [, $scope] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $candidate = rawurldecode($key);
        $target = site_url("organization/$companyId/payroll/drafts/$draftId/attendance/people/" . rawurlencode($candidate));
        try {
            (new PayrollAttendanceReconciliation(db_connect()))->changeLine($scope, $draftId, $candidate, (int) auth()->id(), $this->request->getPost());
            return redirect()->to($target)->with('admin_notice', 'Payroll attendance line updated.');
        } catch (DomainException $error) {
            return redirect()->to($target)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Payroll attendance line failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to($target)->with('admin_error', 'Unable to save the line. Reload it before trying again.');
        }
    }
}
