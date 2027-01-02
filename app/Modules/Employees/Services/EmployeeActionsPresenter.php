<?php

namespace App\Modules\Employees\Services;

use App\Modules\Access\Services\ModuleActionAccess;
use DomainException;

final class EmployeeActionsPresenter
{
    /** Only these local destinations may follow a confirmed activation. */
    private const SECTIONS = [
        'employment' => ['Employment history', 'clock', 'employees'],
        'profile-requests' => ['Profile requests', 'audit', 'employees'],
        'probation' => ['Probation review', 'calendar', 'employees'],
        'training' => ['Training history', 'file', 'training'],
        'performance' => ['Performance & yearly increment', 'audit', 'performance'],
        'offboarding' => ['Offboarding & assets', 'file', 'employees'],
        'locations' => ['Attendance locations', 'building', 'attendance_location'],
        'payroll' => ['Salary & Compensation', 'deduction', 'payroll_inputs'],
        'deductions' => ['Deduction plans', 'deduction', 'payroll_inputs'],
    ];

    public function setupDestination(mixed $section, array $permissions): string
    {
        if ($section === '' && in_array('employees', $permissions, true)) {
            return '';
        }
        $permission = is_string($section) ? (self::SECTIONS[$section][2] ?? null) : null;
        $allowed = $permission === 'performance'
            ? ModuleActionAccess::allows($permissions, 'performance', 'view', false)
            : $permission !== null && in_array($permission, $permissions, true);
        if (! $allowed || ! in_array('employees', $permissions, true)) {
            throw new DomainException('Choose an available employee action.');
        }
        return $section;
    }

    public function sectionPath(string $base, int $id, string $section): string
    {
        return $section === 'locations' ? "$base/attendance/location/employees/$id"
            : "$base/employees/$id" . ($section === '' ? '' : "/$section");
    }

    private function section(array $row, string $base, string $key): array
    {
        [$label, $icon] = self::SECTIONS[$key];
        if ($row['isDraft']) {
            return $this->editor($label, 'complete-setup-' . $key, $icon) + ['destination' => $key];
        }
        return $this->link($label, $this->sectionPath($base, (int) $row['employee']['id'], $key), $icon);
    }

    public function shortcuts(array $row, array $permissions, string $base): array
    {
        $path = $row['detailPath'];
        $groups = $this->groups($row, $permissions, $base);
        $available = array_column(array_merge(...array_values($groups)), null, 'label');
        $shortcuts = [];

        // Fill the menu with the highest-priority actions allowed for this record.
        foreach ([
            'Quick edit', 'Edit employee', 'Create invitation', 'Manage pending invitation', 'Work schedule', 'Salary & Compensation', 'Attendance locations',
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
                if (! empty($row['canQuickEdit'])) {
            $groups['Employee record'][] = $this->editor('Quick edit', 'quick-job', 'edit');
        }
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
        $groups['Employment'] = [
            $this->section($row, $base, 'employment'),
            $this->section($row, $base, 'profile-requests'),
        ];
        if ($row['hasProbation']) {
            $groups['Employment'][] = $this->section($row, $base, 'probation');
        }
        if ($permissions['canManageTraining']) {
            $groups['Employment'][] = $this->section($row, $base, 'training');
        }
        if (! empty($permissions['canViewPerformance'])) {
            $groups['Employment'][] = $this->section($row, $base, 'performance');
        }
        $groups['Employment'][] = $this->section($row, $base, 'offboarding');

        $groups['Attendance'] = [];
        if ($row['hasSchedule']) {
            $groups['Attendance'][] = $this->editor('Work schedule', $row['recordKey'] . '-schedule', 'calendar');
        }
        $groups['Attendance'][] = $this->link('Work branches', "$path/work-branches", 'building');
        if ($row['canManageLocation']) {
            $groups['Attendance'][] = $this->section($row, $base, 'locations');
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
            $groups['Payroll'] = [$this->section($row, $base, 'payroll')];
            if ($row['isDraft']) {
                $groups['Payroll'][] = $this->link('Bank details', "$path/private/bank", 'deduction');
                $groups['Payroll'][] = $this->section($row, $base, 'deductions');
                $groups['Payroll'][] = $this->link('Statutory IDs', "$path/private/statutory", 'key');
            }
        }
        if (($row['isDraft'] || (! isset($row['employee']['user_id']) && ! empty($row['employee']['active']))) && $permissions['canInvite']) {
            $groups['Account setup'] = [$row['pending']
                ? $this->editor('Manage pending invitation', 'cancel-employee-invitation', 'mail')
                : ['label' => 'Create invitation', 'icon' => 'mail', 'submit' => true,
                    'action' => $row['isDraft'] ? 'invite' : 'invite-login']];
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
