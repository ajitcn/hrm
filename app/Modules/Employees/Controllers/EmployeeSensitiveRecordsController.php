<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Employees\Services\EmployeeSensitiveRecords;
use App\Modules\Payroll\Services\EmployeePayrollProfiles;
use DomainException;
use RuntimeException;

final class EmployeeSensitiveRecordsController extends EmployeeRecordController
{
    private const PERMISSIONS = ['bank' => 'payroll_inputs', 'identity' => 'employee_identity', 'statutory' => 'payroll_inputs'];

    public function index(int $companyId, int $employeeId, string $kind, string $owner = 'employee')
    {
        $draft = $owner === 'onboarding';
        try {
            $data = $this->record($companyId, $employeeId, self::PERMISSIONS[$kind], $draft);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = $this->path($companyId, $employeeId, $kind, $draft);
        $title = EmployeeSensitiveRecords::TITLES[$kind];
        $fields = EmployeeSensitiveRecords::FIELDS[$kind];
        $reasons = EmployeeSensitiveRecords::REASONS;
        $error = '';
        $record = [];
        try {
            if (! EmployeeRecordEncryption::available()) {
                throw new DomainException('Private records require a configured encryption key.');
            }
            $record = (new EmployeeSensitiveRecords(db_connect()))->summary($data['employee'], $draft, $kind, (int) auth()->id());
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        }
        $canEdit = $draft || (int) $data['employee']['user_id'] !== (int) auth()->id();
        $canReveal = false;
        $canClear = false;
        $metrics = [];
        $privateActions = [];
        if ($error === '') {
            $recorded = count(array_filter($record['masked'], static fn (string $value): bool => $value !== ''));
            $metrics = ['Fields recorded' => $recorded, 'Not recorded' => count($fields) - $recorded];
            $canReveal = $recorded > 0 && $this->canReveal($data['permissions']);
            $canClear = $canEdit && $recorded > 0;
            if ($canReveal) {
                $privateActions[] = [
                    'label' => 'View full details', 'href' => '#view-private-record', 'editor' => true, 'icon' => 'key',
                ];
            }
            if ($canEdit) {
                $update = ['label' => 'Update record', 'href' => '#edit-private-record', 'editor' => true, 'icon' => 'edit'];
                if ($canClear) {
                    $privateActions[] = $update;
                    $privateActions[] = ['label' => 'Clear record', 'href' => '#clear-private-record', 'editor' => true, 'icon' => 'archive'];
                } else {
                    $data['primaryRecordAction'] = $update;
                }
            }
        }

        $display = [];
        if ($kind === 'bank' && ! $draft) {
            $display['note'] = EmployeePayrollProfiles::readOnlyReason($data['employee']);
            if ($display['note'] === '') {
                $display['links'][] = [
                    'label' => 'Add salary structure', 'icon' => 'plus',
                    'href' => site_url("organization/$companyId/employees/$employeeId/payroll") . '#salary-structure',
                ];
            }
        }

        return $this->employeePage($data + compact('path', 'title', 'fields', 'reasons', 'record', 'error', 'canEdit', 'privateActions', 'canReveal', 'canClear')
            + ['viewReasons' => EmployeeSensitiveRecords::VIEW_REASONS]
            + $this->sectionSummary($data, 'private/' . $kind, $metrics, $draft, $display), 'sensitive_records')->noCache();
    }

    public function reveal(int $companyId, int $employeeId, string $kind, string $owner = 'employee')
    {
        $draft = $owner === 'onboarding';
        try {
            $data = $this->record($companyId, $employeeId, self::PERMISSIONS[$kind], $draft);
            [, , , $revealBranches] = $this->authorize($companyId, AdminAccess::REVEAL_EMPLOYEE_PRIVATE_RECORDS);
            $revealBranches = AdminAccess::intersectBranches($data['employeeBranches'], $revealBranches);
            AdminAccess::requireBranch($revealBranches, (int) $data['employee']['branch_id']);
        } catch (DomainException) {
            return $this->denied();
        }

        $response = $this->response->noCache();
        if ($this->request->getHeaderLine('X-HRM-Form') !== '1') {
            return $response->setStatusCode(400)->setJSON(['error' => 'Open View full details from the employee record page.']);
        }
        try {
            $values = (new EmployeeSensitiveRecords(db_connect()))->reveal(
                $data['employee'], $draft, $kind, (int) auth()->id(), $this->input('reason'), $revealBranches,
            );
            return $response->setJSON(['values' => $values]);
        } catch (DomainException $error) {
            return $response->setStatusCode(422)->setJSON(['error' => $error->getMessage()]);
        } catch (RuntimeException) {
            // Database errors may include query context. Never return or log identifiers from a failed reveal.
            log_message('error', 'The employee private record reveal could not be audited.');
            return $response->setStatusCode(503)->setJSON(['error' => 'Unable to show full details. Try again later.']);
        }
    }

    public function save(int $companyId, int $employeeId, string $kind, string $owner = 'employee')
    {
        $draft = $owner === 'onboarding';
        try {
            $data = $this->record($companyId, $employeeId, self::PERMISSIONS[$kind], $draft);
        } catch (DomainException) {
            return $this->denied();
        }

        return $this->employeeChange($this->path($companyId, $employeeId, $kind, $draft), function () use ($data, $draft, $kind): void {
            $revision = filter_var($this->request->getPost('revision'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($revision === false) {
                throw new DomainException('Refresh the private record before saving.');
            }
            (new EmployeeSensitiveRecords(db_connect()))->save(
                $data['employee'], $draft, $kind, (int) auth()->id(), $revision, $this->request->getPost(), $data['employeeBranches'],
            );
        }, 'Private employee record updated.');
    }

    private function path(int $companyId, int $employeeId, string $kind, bool $draft): string
    {
        $record = $draft ? "onboarding/$employeeId" : (string) $employeeId;
        return "organization/$companyId/employees/$record/private/$kind";
    }

    private function canReveal(array $permissions): bool
    {
        return in_array(AdminAccess::REVEAL_EMPLOYEE_PRIVATE_RECORDS, $permissions, true);
    }
}
