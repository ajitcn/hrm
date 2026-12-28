<?php

namespace App\Modules\Cases\Controllers;

use App\Modules\Cases\Services\CaseUnavailable;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Controllers\OrganizationController;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

abstract class CaseController extends OrganizationController
{
    protected function employeeContext(): array
    {
        return (new EmployeeModel())->activeForAccount((int) auth()->id()) ?? throw new CaseUnavailable();
    }

    protected function staffContext(int $companyId, string $permission): array
    {
        [$org, $scope, $permissions, $branches] = $this->authorize($companyId, $permission);
        if ($permission !== 'case_review' && $branches !== null) {
            throw new DomainException('Company-wide case access is required.');
        }
        return compact('org', 'scope', 'permissions');
    }

    protected function staffPage(array $data, string $title, string $view)
    {
        return $this->page($data + [
            'section' => 'employees', 'pageTitle' => $title, 'navigationKey' => 'confidential-cases',
            'featureView' => 'App\Modules\Cases\Views\\' . $view,
        ]);
    }

    protected function caseWrite(string $path, callable $operation, string $notice)
    {
        try {
            $destination = $operation() ?? $path;
            return redirect()->to(site_url($destination))->with('admin_notice', $notice);
        } catch (CaseUnavailable) {
            return $this->missing();
        } catch (DomainException $error) {
            return redirect()->to(site_url($path))->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Confidential case write failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to(site_url($path))->with('admin_error', 'The case change could not be saved. Review the case before retrying.');
        }
    }

    protected function missing()
    {
        return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'private, no-store')->setBody('This case or evidence is unavailable.');
    }

    protected function temporarilyUnavailable()
    {
        return $this->response->setStatusCode(503)->setHeader('Cache-Control', 'private, no-store')
            ->setBody('This confidential record is temporarily unavailable.');
    }
}
