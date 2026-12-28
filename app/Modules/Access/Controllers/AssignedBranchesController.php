<?php

namespace App\Modules\Access\Controllers;

use App\Controllers\BaseController;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

final class AssignedBranchesController extends BaseController
{
    public function branches(?int $id = null)
    {
        $query = AdminAccess::branches((int) auth()->id());
        if ($id !== null) {
            $query->where('b.id', $id);
        }
        $branches = $query->orderBy('c.name')->orderBy('b.name')->get()->getResultArray();
        if ($id !== null && $branches === []) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Branch not found.');
        }
        return $this->response->setHeader('Cache-Control', 'no-store')->setBody(view('App\Modules\Access\Views\workspace', ['branches' => $branches, 'detail' => $id !== null]));
    }

}
