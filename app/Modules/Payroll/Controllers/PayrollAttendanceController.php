<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Payroll\Models\PayrollAttendanceEventModel;
use App\Modules\Payroll\Models\PayrollAttendanceLineModel;
use App\Modules\Payroll\Models\PayrollAttendanceSheetModel;
use App\Modules\Payroll\Services\PayrollAttendanceEvidence;
use App\Modules\Payroll\Services\PayrollAttendancePresenter;
use App\Modules\Payroll\Services\PayrollAttendanceReconciliation;
use App\Modules\Payroll\Services\PayrollRunNavigation;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DomainException;

final class PayrollAttendanceController extends PayrollOrganizationController
{
    public function index(int $companyId, int $draftId)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $page = [
            'section' => 'payroll-attendance', 'navigationKey' => 'payroll-preparation', 'pageTitle' => 'Payroll attendance reconciliation',
            'featureView' => 'App\Modules\Payroll\Views\payroll_attendance_sheet',
        ];
        if (! $db->tableExists('hr_payroll_attendance_sheets')) {
            return $this->page(compact('org', 'permissions') + $page + ['workbook' => null]);
        }
        try {
            [$draft, $snapshot] = (new PayrollAttendanceReconciliation($db))->draft($scope, $draftId);
        } catch (DomainException) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Payroll draft unavailable.');
        }

        $model = new PayrollAttendanceSheetModel($db);
        $sheet = $model->forDraft($scope, $draftId);
        $events = new PayrollAttendanceEventModel($db);
        $version = RecordQuery::positiveId($this->request->getGet('version'));
        $frozen = null;
        if ($version !== null) {
            $event = $sheet === null ? null : $events->lockedVersion($scope, (int) $sheet['id'], $version);
            if ($event === null) {
                return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Attendance lock unavailable.');
            }
            $frozen = json_decode($event['payload'], true, flags: JSON_THROW_ON_ERROR);
        }
        $filters = PayrollAttendancePresenter::filters($this->request->getGet());
        $lines = $frozen['lines'] ?? ($sheet === null ? [] : (new PayrollAttendanceLineModel($db))->current($scope, $sheet));
        $history = $filters['view'] === 'history' && $sheet !== null ? $events->history($scope, (int) $sheet['id']) : [];
        $evidence = $frozen === null
            ? (new PayrollAttendanceEvidence($db))->assess($scope, $org, $snapshot, (int) auth()->id(), new DateTimeImmutable())
            : ['branches' => $frozen['branches'], 'block' => null, 'hash' => ''];
        $filed = $model->hasFiledPayslip($scope, $snapshot['month']);
        $otherLock = $model->lockedForMonth($scope, $snapshot['month']);
        $presenter = new PayrollAttendancePresenter($companyId, $draftId);
        $workbook = $presenter->workbook(
            $draft, $snapshot, $sheet, $lines, $history, $evidence, $filters, $version, $filed,
            $otherLock !== null && (int) $otherLock['draft_id'] !== $draftId ? (int) $otherLock['draft_id'] : null,
            in_array(PayrollAttendanceReconciliation::REVIEW, $permissions, true),
        );
        $links = array_slice($workbook['actions'], 1);
        foreach (['calculationUrl' => 'Draft calculation', 'currentUrl' => 'Current worksheet', 'draftUrl' => 'Payroll draft'] as $key => $label) {
            if (isset($workbook[$key])) {
                $links[] = ['label' => $label, 'href' => $workbook[$key], 'icon' => 'file', 'quiet' => true];
            }
        }
        $primary = $workbook['primary'] ?? array_shift($links);
        return $this->page(compact('org', 'permissions', 'workbook') + $page + [
            'primaryRecordAction' => $primary, 'secondaryRecordActions' => $links,
            'payrollMenuMonth' => substr($snapshot['month'], 0, 7),
            'runNavigation' => PayrollRunNavigation::forDraft($companyId, $draftId, $snapshot['month'], 'attendance', [
                'calculation' => $workbook['calculationUrl'] ?? null,
            ]),
        ]);
    }

    public function change(int $companyId, int $draftId)
    {
        try {
            [, $scope] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $target = site_url("organization/$companyId/payroll/drafts/$draftId/attendance");
        try {
            $version = filter_var($this->request->getPost('version'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($version === false) {
                throw new DomainException('Reload the worksheet before changing it.');
            }
            (new PayrollAttendanceReconciliation(db_connect()))->workflow(
                $scope, $draftId, (int) auth()->id(), $this->input('action'), $version, $this->input('reason'), new DateTimeImmutable(),
            );
            return redirect()->to($target)->with('admin_notice', 'Payroll attendance worksheet updated.');
        } catch (DomainException $error) {
            return redirect()->to($target)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Payroll attendance worksheet failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to($target)->with('admin_error', 'Unable to save the worksheet. Reload it before trying again.');
        }
    }
}
