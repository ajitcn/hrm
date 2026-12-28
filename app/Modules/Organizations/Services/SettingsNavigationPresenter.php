<?php

namespace App\Modules\Organizations\Services;

final class SettingsNavigationPresenter
{
    private const PAGES = [
        'settings' => ['Organization settings', 'Set organization defaults, employment options, and opening leave for new employees.'],
        'work-defaults' => ['Work setup', 'Choose the default assignments for new employees. Set branch overrides or choose when changes take effect.'],
        'shifts' => ['Work setup', 'Define reusable work hours. Assign a shift to an employee or select it as a work default.'],
        'weekly-off' => ['Work setup', 'Define recurring days off for schedules and leave calculations. Assign a pattern to an employee or set a work default.'],
        'attendance-policies' => ['Work setup', 'Manage employee attendance policies. Set minimum working hours and late-arrival grace periods in Work defaults.'],
        'leave-policies' => ['Leave setup', 'Name and document the policies available for employee assignments. Set request eligibility and balance rules on their own pages.'],
        'leave-defaults' => ['Leave setup', 'Choose which leave types employees can request, including during probation, and set request and floating holiday limits.'],
        'leave-setup' => ['Leave setup', 'Create leave types, set opening days for new employees, and review or adjust an employee’s posted balance.'],
        'leave-rules' => ['Leave setup', 'Set how leave renews or accrues, what happens at year close, how comp-off is earned, and who reviews requests.'],
        'leave-credits' => ['Leave setup', 'Post a credit or close a balance year for one employee using an existing leave rule.'],
        'leave-routing' => ['Leave setup', 'Change the reviewer on a pending request. Set routing for new requests in Leave rules.'],
        'payroll-statutory' => ['Payroll compliance', 'Select a scheme and effective month to propose a policy. A separate reviewer decides whether it can apply.'],
    ];

    public function prepare(array $configuration, string $current): ?array
    {
        if (! isset(self::PAGES[$current])) {
            return null;
        }

        $sections = [];
        $allowed = [];
        foreach ($configuration as $group) {
            if ($group['label'] !== 'Settings') {
                continue;
            }
            foreach ($group['sections'] as $section) {
                foreach ($section['links'] as $link) {
                    $key = $link['key'] ?? '';
                    if (isset(self::PAGES[$key])) {
                        $allowed[$key] = $link;
                    }
                }
            }
        }

        foreach (self::PAGES as $key => [$category]) {
            if ($key === 'settings' || ! isset($allowed[$key])) {
                continue;
            }
            $link = $allowed[$key];
            $sections[$category][] = [
                'label' => $link['label'], 'href' => $link['url'], 'icon' => $link['icon'],
            ];
        }

        [$category, $description] = self::PAGES[$current];
        $related = [];
        foreach ($allowed as $key => $link) {
            if ($key !== $current && self::PAGES[$key][0] === $category) {
                $related[] = ['label' => $link['label'], 'href' => $link['url'], 'icon' => $link['icon']];
            }
        }

        return [
            'home' => $allowed['settings']['url'] ?? null, 'hub' => $current === 'settings',
            'category' => $category, 'description' => $description, 'sections' => $sections, 'related' => $related,
        ];
    }
}
