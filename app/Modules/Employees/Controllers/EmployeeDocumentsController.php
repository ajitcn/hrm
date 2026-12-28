<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Access\Services\ModuleActionAccess;
use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeDocumentModel;
use App\Modules\Employees\Services\EmployeeDocumentDirectory;
use App\Modules\Employees\Services\EmployeeDocumentExpiryDirectory;
use App\Modules\Employees\Services\EmployeeDocuments;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeDocumentsController extends EmployeeRecordController
{
    public function index(int $companyId, int $employeeId, string $recordType = 'employee')
    {
        $onboarding = $recordType === 'onboarding';
        try {
            $data = $this->documentContext($companyId, $employeeId, 'view', $onboarding);
        } catch (DomainException) {
            return $this->denied();
        }
        $documents = new EmployeeDocuments(db_connect());
        $data['categories'] = $documents->categories($data['scope']);
        $branch = (new OrganizationReadModel())->branches($data['scope']);
        $zones = array_column($branch, 'timezone', 'id');
        $today = new DateTimeImmutable('today', new DateTimeZone($zones[$data['employee']['branch_id']] ?? $data['org']['timezone']));
        $rows = array_map(static fn (array $row): array => $row + [
            'expiryStatus' => EmployeeDocuments::expiryStatus($row['expires_on'], $today),
            'category' => $data['categories'][$row['category_id']] ?? 'Uncategorized',
        ], (new EmployeeDocumentModel(onboarding: $onboarding))->forEmployee($data['employee']));
        $data['url'] = $this->documentsPath($companyId, $employeeId, $onboarding);
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), array_keys(EmployeeDocumentDirectory::STATUS_TONES));
        $allowed = [];
        foreach (['create', 'update', 'download', 'archive', 'controls'] as $action) {
            $allowed[$action] = $this->allowsDocumentAction($data['permissions'], $action);
        }
        $data['documentActions'] = $allowed;
        $panel = (new EmployeeDocumentDirectory())->prepare($rows, $data['url'], $filters, $allowed);
        $data['canShare'] = ! $onboarding;
        $data['expiryUrl'] = site_url("organization/$companyId/employees/expiring-documents");
        $data['primaryRecordAction'] = $allowed['create'] ? ['label' => 'Upload document', 'href' => '#document-form', 'icon' => 'plus', 'editor' => true] : null;
        return $this->employeePage($data + $panel + $this->sectionSummary($data, 'documents', $panel['metrics'], $onboarding), 'documents');
    }

    public function save(int $companyId, int $employeeId, string $recordType = 'employee')
    {
        $onboarding = $recordType === 'onboarding';
        try {
            $action = match ($this->input('action')) {
                '' => 'create', 'archive' => 'archive', 'controls' => 'controls', 'metadata' => 'update',
                default => throw new DomainException('Choose a valid document action.'),
            };
            $data = $this->documentContext($companyId, $employeeId, $action, $onboarding);
        } catch (DomainException) {
            return $this->denied();
        }
        $employee = $data['employee'];
        return $this->employeeChange($this->documentsPath($companyId, $employeeId, $onboarding), function () use ($employee, $onboarding): void {
            $documents = new EmployeeDocuments(db_connect());
            if ($this->input('action') === 'archive') {
                $documents->archive($employee, (int) auth()->id(), $this->number('document_id') ?? 0, $onboarding);
                return;
            }
            if ($this->input('action') === 'controls') {
                $documents->controls(
                    $employee, (int) auth()->id(), $this->number('document_id') ?? 0, $onboarding,
                    $this->input('employee_visible') === '1', $this->input('legal_hold') === '1', $this->input('retention_review_on'),
                );
                return;
            }
            $category = $this->number('category_id');
            $expires = $this->input('expires_on');
            if ($this->input('action') === 'metadata') {
                $documents->edit($employee, (int) auth()->id(), $this->number('document_id') ?? 0, $onboarding, $category, $expires);
                return;
            }
            $documents->upload($employee, (int) auth()->id(), $this->input('title'), $this->uploadedPdf(), $onboarding, $category, $expires);
        }, 'Employee documents updated.');
    }

    public function download(int $companyId, int $employeeId, int $id, string $recordType = 'employee')
    {
        $onboarding = $recordType === 'onboarding';
        try {
            $data = $this->documentContext($companyId, $employeeId, 'download', $onboarding);
        } catch (DomainException) {
            return $this->denied();
        }
        $document = (new EmployeeDocumentModel(onboarding: $onboarding))->downloadable($data['employee'], $id);
        if ($document === null) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store');
        }
        try {
            $contents = $document['encrypted'] ? (new EmployeeRecordEncryption())->open($document['contents']) : base64_decode($document['contents'], true);
            if ($contents === false) {
                throw new DomainException('Invalid document contents.');
            }
        } catch (DomainException) {
            return $this->response->setStatusCode(503)->setHeader('Cache-Control', 'no-store')->setBody('The private document is temporarily unavailable.');
        }
        (new Administration(db_connect()))->record(
            (int) auth()->id(), 'employee_document.downloaded', $id, $data['employee'], null,
            [($onboarding ? 'onboarding_id' : 'employee_id') => $employeeId],
        );
        return $this->response->download("employee-document-$id.pdf", $contents)
            ->setHeader('Cache-Control', 'private, no-store')->setHeader('X-Content-Type-Options', 'nosniff');
    }

    public function expiring(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $employeeBranches] = $this->authorize($companyId, AdminAccess::EMPLOYEE_VIEW);
            [, , , $documentBranches] = $this->authorizeAction($companyId, 'documents', 'view', in_array('employees', $permissions, true));
            $branches = AdminAccess::intersectBranches($employeeBranches, $documentBranches);
        } catch (DomainException) {
            return $this->denied();
        }
        $retention = $this->request->getGet('view') === 'retention';
        $documents = new EmployeeDocuments(db_connect());
        $rows = $retention ? $documents->retentionDue($scope, $branches) : $documents->expiring($scope, $branches);
        $path = "organization/$companyId/employees/expiring-documents";
        $canArchive = $this->allowsDocumentAction($permissions, 'archive');
        $queue = (new EmployeeDocumentExpiryDirectory())->prepare($rows, $path, $this->request->getGet() ?? [], $retention, [
            'update' => $this->allowsDocumentAction($permissions, 'update'),
            'replace' => $canArchive && $this->allowsDocumentAction($permissions, 'create'),
        ]);
        return $this->employeePage(compact('org', 'permissions') + $queue + [
            'navigationKey' => 'expiring-documents',
            'pageDescription' => 'Review expired documents, upcoming expiry dates, and records due for retention review.',
        ], 'expiring_documents');
    }

    public function saveExpiring(int $companyId, int $employeeId, string $recordType = 'employee')
    {
        $onboarding = $recordType === 'onboarding';
        $action = $this->input('action');
        try {
            $data = $this->documentContext($companyId, $employeeId, 'view', $onboarding);
            $required = match ($action) {
                'update_expiry' => ['update'],
                'replace' => ['create', 'archive'],
                default => throw new DomainException('Choose an available document action.'),
            };
            foreach ($required as $permission) {
                [, , , $branches] = $this->authorizeAction($companyId, 'documents', $permission, in_array('employees', $data['permissions'], true));
                AdminAccess::requireBranch($branches, (int) $data['employee']['branch_id']);
            }
        } catch (DomainException) {
            return $this->denied();
        }

        $path = EmployeeDocumentExpiryDirectory::returnPath($companyId, $this->request->getPost() ?? []);
        return $this->employeeChange($path, function () use ($data, $action, $onboarding): void {
            $documents = new EmployeeDocuments(db_connect());
            $owner = $data['employee'];
            $actor = (int) auth()->id();
            $id = $this->number('document_id') ?? 0;
            $expected = $this->input('expected_expiry');
            $expires = $this->input('expires_on');
            $reason = $this->input('reason');
            if ($action === 'replace') {
                $documents->replace($owner, $actor, $id, $onboarding, $expected, $expires, $this->uploadedPdf(), $reason);
            } else {
                $documents->updateExpiry($owner, $actor, $id, $onboarding, $expected, $expires, $reason);
            }
        }, $action === 'replace' ? 'Replacement uploaded and previous document archived.' : 'Expiry date updated.');
    }

    private function uploadedPdf(): string
    {
        $upload = $this->request->getFile('document');
        if ($upload === null || ! $upload->isValid() || $upload->getSize() > EmployeeDocuments::MAX_BYTES) {
            throw new DomainException('Choose a PDF up to 2 MB.');
        }
        return file_get_contents($upload->getTempName()) ?: '';
    }

    private function allowsDocumentAction(array $permissions, string $action): bool
    {
        return ModuleActionAccess::allows($permissions, 'documents', $action, in_array('employees', $permissions, true));
    }
    private function documentContext(int $companyId, int $employeeId, string $action, bool $onboarding): array
    {
        $data = $this->record($companyId, $employeeId, AdminAccess::EMPLOYEE_VIEW, $onboarding);
        [, , , $branches] = $this->authorizeAction($companyId, 'documents', $action, in_array('employees', $data['permissions'], true));
        AdminAccess::requireBranch($branches, (int) $data['employee']['branch_id']);
        return $data;
    }

    private function documentsPath(int $companyId, int $employeeId, bool $onboarding): string
    {
        $record = $onboarding ? "onboarding/$employeeId" : (string) $employeeId;
        return "organization/$companyId/employees/$record/documents";
    }
}
