<?php

namespace App\Modules\Employees\Services;

use App\Modules\Access\Services\ModuleActionAccess;

final class EmployeeSectionNavigation
{
    public const PAYROLL = ['private/bank', 'private/statutory', 'payroll', 'deductions', 'payslips', 'tax-certificates'];

    public function links(string $path, array $permissions, string $current, bool $draft, bool $taxCertificates, bool $hasProbation): array
    {
        $pages = ['' => ['Employee details', 'employees', 'profile']];
        if (in_array($current, ['documents', 'letters', 'private/identity'], true)) {
            $pages += [
                'documents' => ['Private documents', 'employee_documents', 'file'],
                'letters' => ['Employment letters', 'employee_documents', 'file'],
                'private/identity' => ['Identity records', 'employee_identity', 'key'],
            ];
        } elseif (in_array($current, self::PAYROLL, true)) {
            if (! $draft) {
                $pages['payroll'] = ['Salary & Compensation', 'payroll_inputs', 'deduction'];
                $pages['deductions'] = ['Deduction plans', 'payroll_inputs', 'deduction'];
                if (in_array('payroll_inputs', $permissions, true)) {
                    $pages['employment'] = ['Advances & history', 'employees', 'clock'];
                }
            }
            $pages += [
                'private/bank' => ['Bank details', 'payroll_inputs', 'deduction'],
                'private/statutory' => ['Statutory IDs', 'payroll_inputs', 'key'],
            ];
            if (! $draft) {
                $pages += [
                    'payslips' => ['Payslips', 'payroll_inputs', 'file'],
                ];
                if ($taxCertificates) {
                    $pages['tax-certificates'] = ['Tax certificates', 'payroll_inputs', 'file'];
                }
            }
        } elseif (in_array($current, ['employment', 'profile-requests', 'probation', 'training', 'offboarding', 'exit-settlement', 'performance'], true)) {
            if (! $draft && in_array($current, ['employment', 'performance', 'exit-settlement'], true)) {
                $pages['payroll'] = ['Salary & Compensation', 'payroll_inputs', 'deduction'];
            }
            $pages += [
                'employment' => ['Employment history', 'employees', 'clock'],
                'profile-requests' => ['Profile requests', 'employees', 'audit'],
            ];
            if ($hasProbation || $current === 'probation') {
                $pages['probation'] = ['Probation review', 'employees', 'calendar'];
            }
            $pages += [
                'training' => ['Training history', 'training', 'file'],
                'offboarding' => ['Offboarding & assets', 'employees', 'exit'],
            ];
        } elseif (in_array($current, ['work-branches', 'attendance-locations'], true)) {
            $pages['work-branches'] = ['Work branches', 'employees', 'building'];
        } elseif ($current === 'photo') {
            $pages['photo'] = ['Employee photo', 'employees', 'profile'];
        }

        $links = [];
        foreach ($pages as $key => [$label, $permission, $icon]) {
            if (in_array($permission, $permissions, true)) {
                $links[] = ['label' => $label, 'icon' => $icon, 'current' => $current === $key,
                    'href' => site_url($key === '' ? $path : $path . '/' . $key)];
            }
        }
        if (! $draft && ModuleActionAccess::allows($permissions, 'performance', 'view', false)
            && in_array($current, ['performance', 'employment', 'payroll'], true)) {
            $links[] = ['label' => 'Performance & yearly increment', 'icon' => 'audit', 'current' => $current === 'performance',
                'href' => site_url($path . '/performance')];
        }
        return $links;
    }
}
