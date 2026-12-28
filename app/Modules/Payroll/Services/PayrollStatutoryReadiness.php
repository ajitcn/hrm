<?php

namespace App\Modules\Payroll\Services;

final class PayrollStatutoryReadiness
{
    public function present(array $draft, array $calculation, array $pending, string $path): array
    {
        $branches = [];
        $profiles = [];
        foreach ($calculation['rows'] as $key => $row) {
            if ($row['state'] === 'excluded') {
                continue;
            }
            $branches[$row['branchId']] = $row['branch'];
            $profiles[$key] = $draft['people'][$key]['salary']['profile']['applicability'] ?? [];
        }
        $approved = $calculation['statutory'] ?? [];
        $flags = [];
        foreach (EmployeePayrollProfiles::APPLICABILITY as $scheme => $label) {
            $unset = 0;
            $conflicts = 0;
            foreach ($profiles as $key => $profile) {
                $flag = $profile[$scheme] ?? '';
                $scope = $scheme === 'pt' ? $calculation['rows'][$key]['branchId'] : 'company';
                $unset += (int) ($flag === '');
                $conflicts += (int) ($flag === 'yes' && ($approved["$scheme:$scope"]['coverage'] ?? '') === 'not_applicable');
            }
            if ($unset > 0) {
                $flags[] = $label . ' · ' . $unset . ' employee profiles need an applicability decision';
            }
            if ($conflicts > 0) {
                $flags[] = $label . ' · ' . $conflicts . ' employee profiles conflict with the approved scope';
            }
        }
        $rows = [];
        foreach (PayrollStatutoryPolicies::SCHEMES as $scheme => $name) {
            $scopes = $scheme === 'pt' ? $branches : ['company' => 'Whole company'];
            foreach ($scopes as $scope => $label) {
                $key = "$scheme:$scope";
                $policy = $approved[$key] ?? null;
                $proposed = $pending[$key] ?? null;
                $state = $policy === null ? ($proposed === null ? 'Missing approved policy' : 'Awaiting approval')
                    : ($policy['coverage'] === 'configured' ? 'Approved terms recorded' : 'Non-applicability approved');
                $rows[] = [
                    'name' => $name,
                    'cells' => [
                        $policy === null || $scheme !== 'pt' ? $label : $label . ' · ' . $policy['jurisdiction'],
                        ['badge' => $state, 'active' => $policy !== null],
                        $policy === null ? '' : 'Version #' . $policy['id'] . ' · ' . substr($policy['effective'], 0, 7),
                        $policy['reference'] ?? '',
                    ],
                    'actions' => $policy === null ? [] : [[
                        'label' => 'Open version', 'href' => site_url($path . '/' . $policy['id']), 'icon' => 'file', 'quiet' => true,
                    ]],
                ];
            }
        }
        return [
            'settingsUrl' => site_url($path), 'flags' => $flags,
            'collection' => [
                'key' => 'statutory-payroll-readiness', 'heading' => 'Statutory settings for this draft', 'nameColumn' => 'Scheme',
                'columns' => ['Scope', 'Status', 'Captured version', 'Source reference'],
                'meta' => 'Configuration evidence for review', 'rows' => $rows, 'empty' => 'No scope is available for review.',
            ],
        ];
    }
}
