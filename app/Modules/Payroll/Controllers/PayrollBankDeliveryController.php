<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Payroll\Models\PayrollBankFileModel;
use App\Modules\Payroll\Models\PayrollBankLayoutModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Services\PayrollBankFiles;
use App\Modules\Payroll\Services\PayrollFinalRuns;
use DomainException;

final class PayrollBankDeliveryController extends PayrollOrganizationController
{
    public function layouts(int $companyId)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $model = new PayrollBankLayoutModel();
        if (! $model->ready()) {
            return $this->unavailable();
        }
        $path = "organization/$companyId/payroll/bank-layouts";
        $canPrepare = in_array(PayrollFinalRuns::PREPARE, $permissions, true);
        $rows = [];
        foreach ($model->listing($scope) as $row) {
            $rows[] = [
                'name' => $row['name'], 'cells' => [$row['reference'], ['badge' => ucfirst($row['state']), 'tone' => match ($row['state']) {
                    'approved' => 'success', 'pending' => 'warning', 'rejected' => 'danger', default => 'neutral',
                }]],
                'actions' => [['label' => 'View layout', 'href' => site_url("$path/{$row['id']}"), 'quiet' => true, 'compact' => true, 'icon' => 'file']],
            ];
        }
        $collection = [
            'key' => 'payroll-bank-layouts', 'heading' => 'Bank-approved layouts', 'nameColumn' => 'Layout',
            'columns' => ['Reference', 'Status'], 'rows' => $rows, 'empty' => 'No bank layouts have been proposed.',
        ];
        $form = $canPrepare ? ['key' => bin2hex(random_bytes(16))] : null;
        $primary = $canPrepare ? ['label' => 'Propose bank layout', 'href' => '#create-bank-layout', 'icon' => 'file', 'editor' => true] : null;
        return $this->page(compact('org', 'permissions', 'path', 'collection', 'form') + [
            'section' => 'payroll-final', 'pageTitle' => 'Bank file layouts', 'primaryRecordAction' => $primary,
            'featureView' => 'App\Modules\Payroll\Views\bank_file_layouts',
        ]);
    }

    public function layout(int $companyId, int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $model = new PayrollBankLayoutModel();
        $row = $model->ready() ? $model->scopedRecord($scope, $id) : null;
        if ($row === null) {
            return $this->unavailable();
        }
        $actor = (int) auth()->id();
        $review = in_array(PayrollFinalRuns::APPROVE, $permissions, true);
        if (! $review && (int) $row['prepared_by'] !== $actor && ! in_array(PayrollBankFiles::EXPORT, $permissions, true)) {
            return $this->denied();
        }
        try {
            $specification = json_encode((new PayrollBankFiles(db_connect()))->decode($row), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        } catch (DomainException $error) {
            return $this->unavailable();
        }
        $canDecide = $review && (int) $row['prepared_by'] !== $actor && $row['state'] === 'pending';
        $back = "organization/$companyId/payroll/bank-layouts";
        $path = "$back/$id";
        $primary = $canDecide ? ['label' => 'Review bank layout', 'href' => '#review-bank-layout', 'icon' => 'audit', 'editor' => true] : null;
        return $this->page(compact('org', 'permissions', 'row', 'specification', 'canDecide', 'back', 'path') + [
            'section' => 'payroll-final', 'pageTitle' => 'Bank layout · ' . $row['name'], 'primaryRecordAction' => $primary,
            'featureView' => 'App\Modules\Payroll\Views\bank_file_layout',
        ]);
    }

    public function propose(int $companyId)
    {
        return $this->write($companyId, "organization/$companyId/payroll/bank-layouts", PayrollFinalRuns::PREPARE,
            fn (array $scope, int $actor, PayrollBankFiles $files) => $files->propose($scope, $actor,
                $this->input('name'), $this->input('reference'), $this->input('layout'), $this->input('key')));
    }

    public function decide(int $companyId, int $id)
    {
        return $this->write($companyId, "organization/$companyId/payroll/bank-layouts/$id", PayrollFinalRuns::APPROVE,
            fn (array $scope, int $actor, PayrollBankFiles $files) => $files->decide(
                $scope, $actor, $id, $this->input('decision'), $this->input('reason')));
    }

    public function file(int $companyId, int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $canExport = in_array(PayrollBankFiles::EXPORT, $permissions, true);
        $canReview = in_array(PayrollFinalRuns::APPROVE, $permissions, true);
        if (! $canExport && ! $canReview) {
            return $this->denied();
        }
        $run = (new PayrollFinalRunModel())->record($scope, $id);
        $layouts = new PayrollBankLayoutModel();
        if ($run === null || $run['state'] !== 'locked' || ! $layouts->ready()) {
            return $this->unavailable();
        }
        $files = new PayrollBankFileModel();
        $file = $files->forRun($scope, $id, true);
        $history = $files->history($scope, $id);
        $options = $layouts->listing($scope, 'approved');
        $path = "organization/$companyId/payroll/final/$id/bank-file";
        $back = "organization/$companyId/payroll/final/$id";
        $settings = "organization/$companyId/payroll/bank-layouts";
        $canGenerate = $canExport && $file === null && $run['settled_at'] === null && $options !== [];
        $canVoid = $canReview && $file !== null && (int) $file['generated_by'] !== (int) auth()->id() && $run['settled_at'] === null;
        $primary = $canGenerate ? ['label' => 'Generate bank file', 'href' => '#generate-bank-file', 'icon' => 'file', 'editor' => true] : null;
        if ($canVoid) {
            $primary = ['label' => 'Void bank file', 'href' => '#void-bank-file', 'icon' => 'audit', 'editor' => true];
        }
        $secondary = [
            ['label' => 'Locked run', 'href' => site_url($back), 'icon' => 'file', 'quiet' => true],
            ['label' => 'Bank layouts', 'href' => site_url($settings), 'icon' => 'settings'],
        ];
        $primary ??= array_shift($secondary);
        $requestKey = bin2hex(random_bytes(16));
        return $this->page(compact('org', 'permissions', 'options', 'file', 'path', 'canGenerate',
            'canExport', 'canVoid', 'history', 'requestKey') + [
            'section' => 'payroll-final', 'pageTitle' => 'Bank file · Run #' . $id, 'primaryRecordAction' => $primary,
            'payrollMenuMonth' => substr($run['month_start'], 0, 7),
            'secondaryRecordActions' => $secondary,
            'featureView' => 'App\Modules\Payroll\Views\bank_run_file',
        ]);
    }

    public function generate(int $companyId, int $id)
    {
        if ($this->input('action') === 'void') {
            return $this->write($companyId, "organization/$companyId/payroll/final/$id/bank-file", PayrollFinalRuns::APPROVE,
                fn (array $scope, int $actor, PayrollBankFiles $files) => $files->voidFile(
                    $scope, $actor, $id, (int) $this->input('file_id'), $this->input('reason')));
        }
        return $this->write($companyId, "organization/$companyId/payroll/final/$id/bank-file", PayrollBankFiles::EXPORT,
            fn (array $scope, int $actor, PayrollBankFiles $files) => $files->generate($scope, $actor, $id,
                (int) $this->input('layout_id'), $this->input('payment_date'), strtoupper($this->input('debit_account')), $this->input('key')));
    }

    public function download(int $companyId, int $id)
    {
        try {
            [, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        if (! in_array(PayrollBankFiles::EXPORT, $permissions, true)) {
            return $this->denied();
        }
        try {
            $file = (new PayrollBankFiles(db_connect()))->download($scope, (int) auth()->id(), $id);
        } catch (DomainException $error) {
            return $this->unavailable();
        }
        return $this->response->download($file['filename'], $file['body'])->setHeader('Cache-Control', 'private, no-store');
    }

    private function write(int $company, string $path, string $permission, callable $operation)
    {
        try {
            [, $scope, $permissions] = $this->payrollAttendanceAccess($company);
        } catch (DomainException) {
            return $this->denied();
        }
        if (! in_array($permission, $permissions, true)) {
            return $this->denied();
        }
        if (! (new PayrollBankLayoutModel())->ready()) {
            return $this->unavailable();
        }
        try {
            $operation($scope, (int) auth()->id(), new PayrollBankFiles(db_connect()));
            return redirect()->to(site_url($path))->with('admin_notice', 'Bank file action recorded.');
        } catch (DomainException $error) {
            return redirect()->to(site_url($path))->with('admin_error', $error->getMessage());
        }
    }

    private function unavailable()
    {
        return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('The bank file record is unavailable.');
    }
}
