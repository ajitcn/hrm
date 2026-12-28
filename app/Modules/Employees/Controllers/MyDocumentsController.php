<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Employees\Models\EmployeeDocumentModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Organizations\Services\Administration;
use DomainException;

final class MyDocumentsController extends EmployeeRecordController
{
    public function download(int $id)
    {
        $actor = (int) auth()->id();
        $employee = (new EmployeeModel())->activeForAccount($actor);
        $this->response->setHeader('Cache-Control', 'private, no-store')->setHeader('X-Content-Type-Options', 'nosniff');
        if ($employee === null) {
            return $this->denied();
        }
        $document = (new EmployeeDocumentModel())->shared($employee, $id);
        if ($document === [] || ! $document['encrypted']) {
            return $this->response->setStatusCode(404);
        }
        try {
            $contents = (new EmployeeRecordEncryption())->open($document['contents']);
        } catch (DomainException) {
            return $this->response->setStatusCode(503)->setBody('The private document is temporarily unavailable.');
        }
        (new Administration(db_connect()))->record($actor, 'employee_document.self_downloaded', $id, $employee, null, null);
        return $this->response->download("employee-document-$id.pdf", $contents)
            ->setHeader('Cache-Control', 'private, no-store')->setHeader('X-Content-Type-Options', 'nosniff');
    }
}
