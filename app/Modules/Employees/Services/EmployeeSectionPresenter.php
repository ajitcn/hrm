<?php

namespace App\Modules\Employees\Services;

use App\Modules\Organizations\Models\OrganizationReadModel;

final class EmployeeSectionPresenter
{
    public function prepare(array $data, string $current, array $metrics = [], bool $draft = false, array $display = []): array
    {
        $employee = $data['employee'];
        $permissions = $data['permissions'];
        $db = db_connect();
        $path = 'organization/' . $employee['company_id'] . '/employees/' . ($draft ? 'onboarding/' : '') . $employee['id'];
        $hasPhoto = in_array('employees', $permissions, true) && (new EmployeePhoto($db))->visible($employee, $draft);
        $hasTaxCertificates = ! $draft && in_array($current, EmployeeSectionNavigation::PAYROLL, true)
            && in_array('payroll_inputs', $permissions, true) && $db->tableExists('hr_employee_tax_certificates');
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        $links = (new EmployeeSectionNavigation())->links(
            $path, $permissions, $current, $draft, $hasTaxCertificates, ! empty($profile['probation_review_date']),
        );

        $metricTiles = [];
        foreach ($metrics as $label => $value) {
            $metric = is_array($value) ? $value : ['label' => $label, 'count' => $value];
            $metric['value'] = is_int($metric['count']) ? number_format($metric['count']) : $metric['count'];
            $metricTiles[] = $metric;
        }

        return ['employeeSection' => [
            'name' => $employee['name'],
            'branch' => $display['branch'] ?? (new OrganizationReadModel($db))->branchName($data['scope'], (int) $employee['branch_id']),
            'hasPhoto' => $hasPhoto,
            'photoUrl' => $hasPhoto ? site_url($path . '/photo/image') : base_url(EmployeePhoto::DEFAULT_IMAGE),
            'metrics' => $metricTiles,
            'links' => [...$links, ...($display['links'] ?? [])],
            'status' => $display['status'] ?? '',
            'statusTone' => $display['statusTone'] ?? 'neutral',
            'designation' => $display['designation'] ?? '',
            'timezone' => $display['timezone'] ?? '',
            'note' => $display['note'] ?? '',
        ]];
    }
}
