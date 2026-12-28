<?php

namespace App\Modules\Employees\Services;

final class EmployeeActionsPresenter
{
    public function shortcuts(array $row, array $permissions, string $base): array
    {
        $path = $row['detailPath'];
        $groups = $this->groups($row, $permissions, $base);
        $available = array_column(array_merge(...array_values($groups)), null, 'label');
        $shortcuts = [];

        // Fill the menu with the highest-priority actions allowed for this record.
        foreach ([
            'Edit employee', 'Create invitation', 'Manage pending invitation', 'Work schedule', 'Attendance locations',
            'Private documents', 'Employment history', 'Work branches', 'Profile requests', 'Employee photo',
        ] as $label) {
            if (! isset($available[$label])) {
                continue;
            }
            $action = $available[$label];
            if (! empty($action['submit'])) {
                $action = ['label' => 'Create invitation', 'icon' => 'mail', 'href' => site_url($path) . '#employee-invitation'];
            } elseif (! empty($action['editor'])) {
                $action['href'] = site_url($path) . $action['href'];
            }
            $shortcuts[] = $action;
            if (count($shortcuts) === 5) {
                break;
            }
        }
        if ($permissions['canManageEmployees'] && count($shortcuts) < 5) {
            $shortcuts[] = $this->link('View profile', $path, 'profile');
        }
        return $shortcuts;
    }

    public function groups(array $row, array $permissions, string $base): array
    {
        if (! $permissions['canManageEmployees']) {
            $groups = $permissions['canUpdateEmployee']
                ? ['Employee record' => [$this->editor('Edit employee', $row['editDialogId'], 'edit')]]
                : [];
            if ($permissions['canManageDocuments']) {
                $groups['Documents'] = [$this->link('Private documents', $row['detailPath'] . '/documents', 'file')];
            }
            if (! $row['isDraft'] && ! empty($permissions['canViewPerformance'])) {
                $groups['Employment'] = [$this->link('Performance & yearly increment', $row['detailPath'] . '/performance', 'audit')];
            }
            return $groups;
        }
        $path = $row['detailPath'];
        $groups = [
            'Employee record' => [
                $this->editor('Edit employee', $row['editDialogId'], 'edit'),
                $this->link('Employee photo', "$path/photo", 'profile'),
            ],
        ];
        if (! $row['isDraft']) {
            $groups['Employment'] = [
                $this->link('Employment history', "$path/employment", 'clock'),
                $this->link('Profile requests', "$path/profile-requests", 'audit'),
            ];
            if ($row['hasProbation']) {
                $groups['Employment'][] = $this->link('Probation review', "$path/probation", 'calendar');
            }
            if ($permissions['canManageTraining']) {
                $groups['Employment'][] = $this->link('Training history', "$path/training", 'file');
            }
            if (! empty($permissions['canViewPerformance'])) {
                $groups['Employment'][] = $this->link('Performance & yearly increment', "$path/performance", 'audit');
            }
            $groups['Employment'][] = $this->link('Offboarding & assets', "$path/offboarding", 'file');
        }

        $groups['Attendance'] = [];
        if ($row['hasSchedule']) {
            $groups['Attendance'][] = $this->editor('Work schedule', $row['recordKey'] . '-schedule', 'calendar');
        }
        $groups['Attendance'][] = $this->link('Work branches', "$path/work-branches", 'building');
        if ($row['canManageLocation']) {
            $groups['Attendance'][] = $this->link('Attendance locations', $base . '/attendance/location/employees/' . $row['employee']['id'], 'building');
        }
        if ($permissions['canManageDocuments']) {
            $groups['Documents'] = [$this->link('Private documents', "$path/documents", 'file')];
        }
        if ($permissions['canManageLetters']) {
            $groups['Documents'][] = $this->link('Employment letters', "$path/letters", 'file');
        }
        if ($permissions['canManageIdentity']) {
            $groups['Documents'][] = $this->link('Identity records', "$path/private/identity", 'key');
        }
        if ($permissions['canManageBank']) {
            $groups['Payroll'] = [$this->link('Bank details', "$path/private/bank", 'deduction')];
            if ($row['isDraft']) {
                $groups['Payroll'][] = $this->link('Statutory IDs', "$path/private/statutory", 'key');
            } else {
                $groups['Payroll'][] = $this->link('Payroll profile and payslips', "$path/payroll", 'deduction');
                $groups['Payroll'][] = $this->link('Deduction plans', "$path/deductions", 'deduction');
            }
        }
        if ($row['isDraft'] && $permissions['canInvite']) {
            $groups['Account setup'] = [$row['pending']
                ? $this->editor('Manage pending invitation', 'cancel-employee-invitation', 'mail')
                : ['label' => 'Create invitation', 'icon' => 'mail', 'submit' => true]];
        }
        return $groups;
    }

    private function link(string $label, string $path, string $icon): array
    {
        return ['label' => $label, 'href' => site_url($path), 'icon' => $icon];
    }

    private function editor(string $label, string $id, string $icon): array
    {
        return ['label' => $label, 'href' => '#' . $id, 'icon' => $icon, 'editor' => true];
    }
}
