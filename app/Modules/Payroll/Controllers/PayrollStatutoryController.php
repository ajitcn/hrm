<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Payroll\Models\PayrollStatutoryPolicyModel;
use App\Modules\Payroll\Services\PayrollStatutoryPolicies;
use App\Modules\Payroll\Services\PayrollStatutoryPresenter;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeZone;
use DomainException;

final class PayrollStatutoryController extends PayrollOrganizationController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/payroll/statutory";
        $view = [
            'section' => 'payroll-statutory', 'pageTitle' => 'Statutory payroll',
            'pageDescription' => 'Review effective-dated statutory payroll policies.',
            'featureView' => 'App\Modules\Payroll\Views\statutory_policies',
        ];
        $db = db_connect();
        $policies = new PayrollStatutoryPolicyModel($db);
        if (! PayrollStatutoryPolicies::supportsCountry($org) || ! $policies->ready()) {
            $message = PayrollStatutoryPolicies::supportsCountry($org) ? 'Apply the statutory payroll migration to open this page.'
                : 'This workspace supports India (INR) and Bangladesh (BDT) payroll.';
            return $this->page(compact('org', 'permissions', 'message') + $view + ['queue' => null]);
        }
        $presenter = new PayrollStatutoryPresenter($path, new DateTimeZone($org['timezone']), PayrollStatutoryPolicies::schemes($org));
        $branches = array_column((new OrganizationReadModel($db))->branches($scope), null, 'id');
        $filters = $presenter->filters($this->request->getGet());
        $form = null;
        if (in_array(PayrollStatutoryPolicies::MANAGE, $permissions, true)) {
            $copy = null;
            if ($this->request->getGet('copy') !== null) {
                $id = RecordQuery::positiveId($this->request->getGet('copy'));
                $copy = $id === null ? null : $policies->record($scope, $id);
                if ($copy === null) {
                    return $this->unavailable();
                }
            }
            $form = $presenter->form($branches, $copy);
        }
        $queue = $presenter->queue($policies->queue($scope, $filters), $filters, $branches, $form);
        $primary = $form === null ? null : [
            'label' => $form['title'], 'href' => '#statutory-propose', 'icon' => 'plus', 'editor' => true,
        ];
        return $this->page(compact('org', 'permissions', 'queue') + $view + ['primaryRecordAction' => $primary]);
    }

    public function detail(int $companyId, int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $model = new PayrollStatutoryPolicyModel($db);
        $record = PayrollStatutoryPolicies::supportsCountry($org) && $model->ready() ? $model->record($scope, $id) : null;
        if ($record === null) {
            return $this->unavailable();
        }
        $branches = array_column((new OrganizationReadModel($db))->branches($scope), null, 'id');
        $policy = new PayrollStatutoryPolicies($db);
        $presenter = new PayrollStatutoryPresenter("organization/$companyId/payroll/statutory", new DateTimeZone($org['timezone']),
            PayrollStatutoryPolicies::schemes($org));
        $entry = $presenter->detail($record, $branches, $policy->actions($record, (int) auth()->id(), $permissions),
            in_array(PayrollStatutoryPolicies::MANAGE, $permissions, true));
        return $this->page(compact('org', 'permissions', 'entry') + [
            'section' => 'payroll-statutory', 'pageTitle' => $entry['title'], 'pageDescription' => '',
            'primaryRecordAction' => $entry['primary'], 'featureView' => 'App\Modules\Payroll\Views\statutory_policy',
        ]);
    }

    public function propose(int $companyId)
    {
        try {
            [, $scope] = $this->payrollAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = site_url("organization/$companyId/payroll/statutory");
        try {
            $id = (new PayrollStatutoryPolicies(db_connect()))->propose($scope, (int) auth()->id(), $this->request->getPost());
            return redirect()->to("$path/$id")->with('admin_notice', 'Policy submitted for a separate review.');
        } catch (DomainException $error) {
            return redirect()->to($path . '#statutory-propose')->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            return $this->databaseError($path, $error);
        }
    }

    public function decide(int $companyId, int $id)
    {
        try {
            [, $scope] = $this->payrollAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = site_url("organization/$companyId/payroll/statutory/$id");
        try {
            (new PayrollStatutoryPolicies(db_connect()))->decide($scope, (int) auth()->id(), $id, $this->input('decision'), $this->input('reason'));
            return redirect()->to($path)->with('admin_notice', 'Policy decision recorded.');
        } catch (DomainException $error) {
            return redirect()->to($path)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            return $this->databaseError($path, $error);
        }
    }

    private function unavailable()
    {
        return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Statutory payroll policy unavailable.');
    }

    private function databaseError(string $path, DatabaseException $error)
    {
        log_message('error', 'Statutory payroll policy update failed with database code {code}.', ['code' => $error->getCode()]);
        return redirect()->to($path)->with('admin_error', 'Unable to save the policy change. Check the current version before retrying.');
    }
}
