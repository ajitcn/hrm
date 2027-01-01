<?php

namespace App\Modules\Employees\Services;

final class EmployeeImportPresenter
{
    public function present(array $review, string $token): array
    {
        $issues = $ready = [];
        foreach ($review['items'] as $line => $item) {
            $reference = [];
            foreach ($item['reference'] as $label => $value) {
                $reference[] = "$label · $value";
            }
            $job = array_filter([$item['company'], $item['branch'], $item['type'], display_date($item['start'])], 'strlen');
            if ($item['role'] !== '') {
                $job[] = ($item['designationId'] === null ? 'Job Role · ' : 'Designation · ') . $item['role'];
            }
            $result = $item['errors'] === []
                ? ['badge' => 'Ready', 'tone' => 'success', 'errors' => []]
                : ['badge' => 'Error', 'tone' => 'danger', 'errors' => $item['errors']];
            $row = [
                'name' => "Row $line · " . ($item['name'] ?: 'Missing name'), 'subtitle' => $item['email'],
                'cells' => [$item['number'] === '' ? 'Automatic' : $item['number'], implode(' · ', $job), implode(' / ', $reference), $result],
            ];
            if ($item['errors'] === []) {
                $ready[] = $row;
            } else {
                $issues[] = $row;
            }
        }
        $count = count($review['items']);
        return [
            'token' => $token, 'canImport' => $review['signature'] !== null,
            'button' => $count === 1 ? 'Import 1 draft' : "Import $count drafts",
            'collection' => [
                'key' => 'employee-import-review', 'heading' => 'Review employees',
                'meta' => $count . ' total · ' . count($ready) . ' ready · ' . count($issues) . ' to fix',
                'nameColumn' => 'Employee', 'columns' => ['Employee number', 'Job information', 'Source references', 'Validation'],
                'cellViews' => [3 => 'App\Modules\Employees\Views\import_validation'],
                'readOnly' => true, 'responsiveRows' => true, 'rows' => [...$issues, ...$ready],
            ],
        ];
    }
}
