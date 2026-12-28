<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Services\EmployeeHistoryPresenter;
use App\Modules\Employees\Services\EmploymentLifecycle;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DateTimeZone;
use DomainException;

final class EmploymentController extends EmployeeRecordController
{
    public function index(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId);
        } catch (DomainException) {
            return $this->denied();
        }
        $employee = $data['employee'];
        $records = new OrganizationReadModel();
        $zones = array_column($records->branches($data['scope']), 'timezone', 'id');
        $zone = new DateTimeZone($zones[$employee['branch_id']] ?? $data['org']['timezone']);
        $canViewPayroll = in_array('payroll_inputs', $data['permissions'], true);
        $actor = (int) auth()->id();
        $canManage = (int) $employee['user_id'] !== $actor;
        $recoveryCurrency = $canManage && $canViewPayroll ? $data['org']['currency'] : null;
        $data += (new EmployeeHistoryPresenter())->prepare(
            $employee, $data['scope'], $zone, $canViewPayroll, $recoveryCurrency, $this->request->getGet() ?? [],
        );
        $data['exited'] = (new EmployeeHistoryModel())->hasExited($employee);
        $status = $data['exited'] ? 'Exited' : ($employee['active'] ? 'Active' : 'Inactive');
        $statusTone = match ($status) {
            'Active' => 'success',
            'Exited' => 'danger',
            default => 'neutral',
        };
        $path = "organization/$companyId/employees/$employeeId";
        $data['url'] = "$path/employment";
        $data['advanceUrl'] = "$path/advance-records";
        $data['designations'] = $canManage && $employee['active'] ? array_diff_key(
            array_column($records->catalog($data['scope'], 'designation'), 'name', 'id'),
            [$employee['designation_id'] ?? 0 => true],
        ) : [];
        $data['canManage'] = $canManage;
        $data['canRecordAdvance'] = $canManage && $canViewPayroll && in_array($data['org']['currency'], ['INR', 'BDT'], true);
        $data['historyActions'] = [];
        if ($canManage) {
            $data['historyActions'][] = ['label' => 'Manage status', 'href' => '#employment-status', 'icon' => 'settings', 'editor' => true];
        }
        if ($data['canRecordAdvance']) {
            $data['historyActions'][] = ['label' => 'Record advance payment', 'href' => '#record-advance', 'icon' => 'deduction', 'editor' => true];
            if ($data['advanceOptions'] !== []) {
                $data['historyActions'][] = ['label' => 'Void advance record', 'href' => '#void-advance', 'icon' => 'audit', 'editor' => true];
            }
        }
        if ($data['designations'] !== []) {
            $data['primaryRecordAction'] = ['label' => 'Record promotion', 'href' => '#record-promotion', 'icon' => 'plus', 'editor' => true];
        } elseif ($data['canRecordAdvance']) {
            $data['primaryRecordAction'] = ['label' => 'Record advance payment', 'href' => '#record-advance', 'icon' => 'plus', 'editor' => true];
            $data['historyActions'] = array_filter($data['historyActions'], static fn (array $link): bool => $link['href'] !== '#record-advance');
        }
        return $this->employeePage($data + $this->sectionSummary($data, 'employment', [
            'History entries' => $data['timeline']['total'], 'Scheduled' => $data['timeline']['scheduledCount'],
        ], display: [
            'branch' => $data['homeBranch'], 'status' => $status, 'statusTone' => $statusTone,
            'designation' => $data['designation'] === 'Unassigned' ? '' : $data['designation'],
        ]), 'employment');
    }

    public function save(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/employees/$employeeId/employment";
        $lifecycle = new EmploymentLifecycle(db_connect());
        $action = $this->input('action');
        if ($action === 'promote') {
            return $this->employeeChange($path, fn () => $lifecycle->promote(
                $data['scope'], $employeeId, (int) auth()->id(), $this->number('current_designation'),
                $this->number('designation_id'), $this->input('reason'), $data['employeeBranches'],
            ), 'Promotion recorded.');
        }
        $noticeRevision = $this->number('notice_revision');
        $returnPath = $action === 'exited' && $noticeRevision !== null
            ? "organization/$companyId/employees/$employeeId/offboarding" : $path;
        return $this->employeeChange($returnPath,
            fn () => $lifecycle->change(
                $data['scope'], $employeeId, (int) auth()->id(), $action, $this->input('reason'), $noticeRevision, $data['employeeBranches'],
            ),
            $action === 'exited' ? 'Exit recorded. The employee is inactive and organization access has been revoked.' : 'Employment status updated.',
        );
    }
}
