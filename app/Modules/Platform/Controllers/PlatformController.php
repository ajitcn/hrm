<?php

namespace App\Modules\Platform\Controllers;

use App\Controllers\BaseController;
use App\Modules\Platform\Models\PlatformReadModel;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeZone;
use DomainException;

abstract class PlatformController extends BaseController
{
    protected function page(string $name, array $data)
    {
        helper('form');
        return $this->response->setHeader('Cache-Control', 'no-store')->setBody(view('App\Modules\Platform\Views\\' . $name, $data));
    }

    protected function change(string $path, callable $action)
    {
        try {
            return redirect()->to(site_url($path))->with('admin_notice', $action(new Administration(db_connect())));
        } catch (DomainException $error) {
            return redirect()->to(site_url($path))->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Administration save failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to(site_url($path))->with('admin_error', 'Unable to save the change. Check the record and retry.');
        }
    }

    protected function pageNumber(): int
    {
        return min(100000, $this->positive($this->request->getGet('page')) ?? 1);
    }

    protected function positive(mixed $value): ?int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    protected function input(string $name): string
    {
        $value = $this->request->getPost($name);
        return is_string($value) ? $value : '';
    }
}
