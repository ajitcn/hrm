<?php

namespace App\Modules\Organizations\Controllers;

use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

abstract class OrganizationRecordController extends OrganizationController
{
    protected function recordWrite(string $path, callable $operation, string $notice)
    {
        try {
            $destination = $operation();
            return redirect()->to(site_url(is_string($destination) ? $destination : $path))->with('admin_notice', $notice);
        } catch (DomainException $error) {
            return redirect()->to(site_url($path))->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Organization record write failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to(site_url($path))->with('admin_error', 'The change could not be saved. Check the current record before retrying.');
        }
    }

    protected function selfRecordPage(string $view, array $data)
    {
        helper('form');
        return $this->response->setHeader('Cache-Control', 'private, no-store')
            ->setBody(view($view, $data, ['saveData' => false]));
    }
}
