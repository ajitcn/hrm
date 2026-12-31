<?php

namespace App\Modules\Employees\Services;

final class ManagerImportPresenter
{
    public function present(array $result, string $token): array
    {
        $issues = $ready = [];
        $removals = 0;
        [$left, $right] = EmployeeWorkbook::MANAGER_HEADERS;
        foreach ($result['items'] as $line => $item) {
            $employee = $item['employee'];
            $manager = $item['manager'];
            $errors = $item['errors'];
            $assigned = $item['row'][$right] === '' ? 'Unassigned' : $item['row'][$right];
            if ($errors) {
                $status = ['badge' => 'Error', 'tone' => 'danger'];
            } elseif (! isset($result['changes'][$line])) {
                $status = ['badge' => 'Unchanged', 'tone' => 'neutral'];
            } elseif ($manager === null) {
                ++$removals;
                $status = ['badge' => 'Remove manager', 'tone' => 'warning'];
            } else {
                $status = ['badge' => 'Ready', 'tone' => 'success'];
            }
            $row = [
                'name' => "Row $line · " . ($employee['name'] ?? 'Unknown employee'),
                'subtitle' => $item['row'][$left] . (! empty($employee['draft']) ? ' · Draft' : ''),
                'cells' => [$item['current'], $manager ? $manager['name'] . ' · ' . $manager['number'] : $assigned,
                    $status + compact('errors')],
            ];
            if ($errors) {
                $issues[] = $row;
            } else {
                $ready[] = $row;
            }
        }
        $count = count($result['changes']);
        return [
            'token' => $token, 'valid' => $result['valid'], 'canApply' => $result['signature'] !== null,
            'removalNotice' => match ($removals) {
                0 => '',
                1 => 'One employee will have their current manager removed.',
                default => "$removals employees will have their current managers removed.",
            },
            'button' => $count === 1 ? 'Apply 1 change' : "Apply $count changes",
            'collection' => [
                'key' => 'manager-assignment-review', 'heading' => 'Review assignments',
                'meta' => count($result['items']) . " total · $count to change · " . count($issues) . ' to fix',
                'nameColumn' => 'Employee', 'columns' => ['Current manager', 'Assigned to', 'Validation'],
                'cellViews' => [2 => 'App\Modules\Employees\Views\import_validation'],
                'readOnly' => true, 'responsiveRows' => true, 'rows' => [...$issues, ...$ready],
            ],
        ];
    }
}
