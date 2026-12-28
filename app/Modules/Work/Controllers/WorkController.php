<?php

namespace App\Modules\Work\Controllers;

use App\Modules\Organizations\Controllers\OrganizationController;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

abstract class WorkController extends OrganizationController
{
    protected function workPage(array $data, string $view, string $title, string $key)
    {
        return $this->page($data + [
            'section' => 'tasks', 'navigationKey' => $key, 'pageTitle' => $title,
            'featureView' => 'App\\Modules\\Work\\Views\\' . $view,
        ]);
    }

    protected function workWrite(string $path, callable $operation, string $notice)
    {
        try {
            $destination = $operation();
            return redirect()->to(site_url(is_string($destination) ? $destination : $path))->with('admin_notice', $notice);
        } catch (DomainException $error) {
            return redirect()->to(site_url($path))->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Work record write failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to(site_url($path))->with('admin_error', 'The change could not be saved. Check the current record before retrying.');
        }
    }
}
