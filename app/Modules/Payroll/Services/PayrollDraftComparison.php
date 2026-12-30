<?php

namespace App\Modules\Payroll\Services;

final class PayrollDraftComparison
{
    private const EMPLOYEE_FIELDS = [
        'name' => 'Name', 'number' => 'Employee number', 'branchId' => 'Home branch', 'branch' => 'Home branch',
        'active' => 'Account state', 'joined' => 'Joining date', 'lifecycle' => 'Employment dates', 'salary' => 'Salary version or structure',
        'oneTime' => 'One-time inputs', 'planDeductions' => 'Approved deduction plans',
        'draftDeductions' => 'Deduction drafts', 'advances' => 'Recorded advances',
        'checks' => 'Input checks', 'ptGroup' => 'Professional tax schedule',
    ];
    private const BRANCH_FIELDS = [
        'name' => 'Branch name', 'timezone' => 'Time zone', 'archived' => 'Branch state',
        'receiptId' => 'Attendance review', 'state' => 'Attendance review',
        'revision' => 'Attendance review', 'recordedAt' => 'Attendance review', 'reviewTimezone' => 'Attendance review',
    ];

    public function changes(array $previous, array $current): array
    {
        $rows = [
            ...$this->compareGroup($previous['people'], $current['people'], self::EMPLOYEE_FIELDS, 'Employee input'),
            ...$this->compareGroup($previous['attendance'], $current['attendance'], self::BRANCH_FIELDS, 'Branch review'),
        ];
        $company = $this->changedFields($previous, $current, ['currency' => 'Currency', 'timezone' => 'Time zone']);
        if (($previous['statutory'] ?? []) !== ($current['statutory'] ?? [])) {
            $company[] = 'Approved statutory policy versions';
        }
        if ($company !== []) {
            $rows[] = ['name' => 'Organization', 'kind' => 'Run settings', 'change' => 'Changed', 'fields' => $company];
        }
        return $rows;
    }

    private function compareGroup(array $before, array $after, array $fields, string $kind): array
    {
        $rows = [];
        foreach (array_keys($after + $before) as $key) {
            if (! isset($before[$key])) {
                $rows[] = ['name' => $after[$key]['name'], 'kind' => $kind, 'change' => 'Added', 'fields' => []];
                continue;
            }
            if (! isset($after[$key])) {
                $rows[] = ['name' => $before[$key]['name'], 'kind' => $kind, 'change' => 'Removed', 'fields' => []];
                continue;
            }
            $changed = $this->changedFields($before[$key], $after[$key], $fields);
            if ($changed !== []) {
                $rows[] = ['name' => $after[$key]['name'], 'kind' => $kind, 'change' => 'Changed', 'fields' => $changed];
            }
        }
        return $rows;
    }

    private function changedFields(array $before, array $after, array $fields): array
    {
        $changed = [];
        foreach ($fields as $key => $label) {
            if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
                $changed[$label] = $label;
            }
        }
        return array_values($changed);
    }
}
