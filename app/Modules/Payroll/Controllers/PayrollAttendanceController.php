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
use App\Modules\Payroll\Services\PayrollDraftRemoval;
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
            $service = new PayrollAttendanceReconciliation($db);
            [$draft, $snapshot] = $service->draft($scope, $draftId);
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
        $queue = null;
        if ($sheet !== null && $version === null && $sheet['active_slot'] === null && ! $filed && ! $evidence['block']) {
            $baseline = json_decode($sheet['evidence_json'], true, flags: JSON_THROW_ON_ERROR);
            if (hash_equals($baseline['hash'], $evidence['hash'])) {
                $queue = $service->queue($scope, (int) auth()->id(),
                    in_array(PayrollAttendanceReconciliation::REVIEW, $permissions, true), $snapshot, $sheet, $lines);
            }
        }
        $presenter = new PayrollAttendancePresenter($companyId, $draftId);
        $workbook = $presenter->workbook(
            $draft, $snapshot, $sheet, $lines, $history, $evidence, $filters, $version, $filed,
            $otherLock !== null && (int) $otherLock['draft_id'] !== $draftId ? (int) $otherLock['draft_id'] : null,
            in_array(PayrollAttendanceReconciliation::REVIEW, $permissions, true), $queue,
        );
        $primary = $workbook['primary'];
        $links = array_slice($workbook['actions'], 1);
        // Restart and reopen invalidate a review cycle. Keep them in the menu during normal processing.
        if (! $workbook['stale'] && in_array($primary['key'] ?? '', ['restart', 'reopen'], true)) {
            array_unshift($links, $primary);
            $primary = null;
            if ($workbook['calculationUrl'] === null) {
                $review = in_array(PayrollAttendanceReconciliation::REVIEW, $permissions, true);
                foreach (['approve' => 'Review next employee', 'submit' => 'Prepare next employee'] as $action => $label) {
                    $key = $service->findCandidate($scope, array_intersect_key($snapshot['people'], $queue['exceptions'] ?? []), $lines, (int) auth()->id(), $action, $review);
                    if ($key !== null) {
                        $primary = ['label' => $label, 'icon' => 'people',
                            'href' => site_url($workbook['path'] . '/people/' . rawurlencode($key))];
                        break;
                    }
                }
            }
        }
        if ($workbook['batchActions']) {
            $links = array_merge(array_slice($workbook['batchActions'], 1), $primary ? [$primary] : [], $links);
            $primary = $workbook['batchActions'][0];
        }
        foreach (['calculationUrl' => 'Draft calculation', 'currentUrl' => 'Current worksheet', 'draftUrl' => 'Payroll draft'] as $key => $label) {
            if (isset($workbook[$key])) {
                $link = ['label' => $label, 'href' => $workbook[$key], 'icon' => 'file'];
                if ($primary === null) {
                    $primary = $link;
                } else {
                    $links[] = $link + ['quiet' => true];
                }
            }
        }
        $removal = $version === null ? (new PayrollDraftRemoval($db))->confirmation($scope, $draft, $permissions) : null;
        if ($removal !== null) {
            $links[] = PayrollDraftRemoval::ACTION;
        }
        return $this->page(compact('org', 'permissions', 'workbook', 'removal') + $page + [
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
            $action = $this->input('action');
            if (in_array($action, ['approve_all', 'prepare_all'], true)) {
                (new PayrollAttendanceReconciliation(db_connect()))->batch(
                    $scope, $draftId, (int) auth()->id(), $action, $this->input('batch_hash'), $this->input('reason'),
                );
                return redirect()->to($target)->with('admin_notice', $action === 'approve_all'
                    ? 'Eligible payable days approved. Exceptions remain separate.' : 'Calculated days sent for independent approval.');
            }
            $version = filter_var($this->request->getPost('version'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($version === false) {
                throw new DomainException('Reload the worksheet before changing it.');
            }
            (new PayrollAttendanceReconciliation(db_connect()))->workflow(
                $scope, $draftId, (int) auth()->id(), $this->input('action'), $version, $this->input('reason'), new DateTimeImmutable(),
                $this->input('leave_pay') ?: 'review',
            );
            if ($this->input('action') === 'lock' && $this->input('next') === 'calculation') {
                return redirect()->to(site_url("organization/$companyId/payroll/drafts/$draftId/calculation"))
                    ->with('admin_notice', 'Attendance locked. Review the calculation before saving.');
            }
            return redirect()->to($target)->with('admin_notice', 'Payroll attendance worksheet updated.');
        } catch (DomainException $error) {
            return redirect()->to($target)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Payroll attendance worksheet failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to($target)->with('admin_error', 'Unable to save the worksheet. Reload it before trying again.');
        }
    }
}
