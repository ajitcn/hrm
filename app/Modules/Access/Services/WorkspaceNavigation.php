<?php

namespace App\Modules\Access\Services;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Platform\Services\TenantEntitlements;

final class WorkspaceNavigation
{
    public function forAccount(int $userId, bool $platform, string $path): array
    {
        if ($platform && $path !== 'organization') {
            return [
                'scope' => 'platform',
                'label' => 'Administration',
                'roots' => [site_url('admin') . '/'],
                'sections' => [
                    [
                        'label' => 'Platform', 'icon' => 'home',
                        'links' => [$this->link('admin', 'Overview', 'home', $path)],
                        'groups' => [],
                    ],
                    [
                        'label' => 'Configuration', 'icon' => 'settings', 'links' => [],
                        'groups' => [
                            $this->group('Organizations', 'building', [
                                $this->link('admin/organization', 'Organization directory', 'building', $path),
                                $this->link('admin/tenants', 'Tenants', 'building', $path),
                                $this->link('admin/access', 'Organization admins', 'key', $path),
                                $this->link('admin/delivery', 'Delivery settings', 'settings', $path, true),
                            ]),
                            $this->group('Audit', 'audit', [
                                $this->link('admin/audit', 'Audit log', 'audit', $path),
                            ]),
                        ],
                    ],
                ],
            ];
        }

        $sections = [];
        $employee = (new EmployeeModel())->activeForAccount($userId);
        if ($employee !== null) {
            $modules = (new TenantEntitlements(db_connect()))->availableModules((int) $employee['tenant_id']);
            $work = array_filter([
                in_array('work', $modules, true) ? $this->link('my-tasks', lang('Workspace.tasks'), 'list', $path, true) : null,
                in_array('work', $modules, true) && db_connect()->tableExists('hr_timesheets')
                    ? $this->link('my-timesheets', 'My timesheets', 'clock', $path) : null,
                in_array('duties', $modules, true) ? $this->link('my-duties', 'My field duties', 'calendar', $path, true) : null,
                in_array('training', $modules, true) ? $this->link('my-training', 'My training', 'file', $path) : null,
            ]);
            $sections[] = [
                'label' => lang('Workspace.selfService'), 'icon' => 'profile',
                'links' => [
                    $this->link('my-attendance', lang('Workspace.attendance'), 'clock', $path),
                    $this->link('my-profile', lang('Workspace.profile'), 'profile', $path, true),
                    $this->link('my-requests', 'My requests', 'audit', $path),
                    $this->link('my-notifications', lang('Workspace.notifications'), 'mail', $path, true),
                ],
                'groups' => [
                    $this->group('Attendance & leave', 'clock', [
                        $this->link('my-attendance/corrections', 'Attendance corrections', 'edit', $path),
                        $this->link('my-attendance/history', 'Attendance history', 'calendar', $path),
                        $this->link('my-attendance/locations', 'My work locations', 'pin', $path),
                        $this->link('my-overtime', 'My overtime', 'clock', $path, true),
                        $this->link('my-leave', lang('Workspace.leave'), 'calendar', $path),
                        $this->link('my-floating-holidays', 'My floating holidays', 'calendar', $path),
                    ]),
                    ...($work === [] ? [] : [$this->group('Work & training', 'list', $work)]),
                    $this->group('Pay & expenses', 'file', [
                        $this->link('my-payslips', lang('Workspace.payslips'), 'file', $path, true),
                        ...(in_array('expenses', $modules, true) ? [$this->link('my-expenses', 'My expenses', 'file', $path, true)] : []),
                        ...(db_connect()->tableExists('hr_employee_tax_certificates') ? [$this->link('my-tax-certificates', 'My tax certificates', 'file', $path)] : []),
                    ]),
                    $this->group('HR support', 'mail', [
                        $this->link('my-helpdesk', 'My HR helpdesk requests', 'mail', $path, true),
                        $this->link('my-cases', 'My confidential cases', 'audit', $path, true),
                        ...(db_connect()->tableExists('hr_employee_thanks') ? [$this->link('my-recognition', 'Team milestones & thanks', 'people', $path)] : []),
                    ]),
                ],
            ];
        }
        $workspace = [];
        if (AdminAccess::organizations($userId) !== []) {
            $workspace[] = $this->link('organization', 'My organizations', 'building', $path);
        }
        $workspace[] = $this->link('workspace/branches', 'My branches', 'building', $path, true);
        $workspace[] = $this->link('invitation', 'Accept invitation', 'mail', $path);
        $sections[] = [
            'label' => 'Workspace', 'icon' => 'building', 'links' => [],
            'groups' => [$this->group('Access', 'key', $workspace)],
        ];
        return [
            'scope' => 'self-service',
            'label' => lang('Workspace.selfService'),
            'roots' => [
                site_url('my-attendance') . '/', site_url('attendance') . '/', site_url('my-leave'), site_url('my-profile'),
                site_url('workspace/branches') . '/', site_url('organization'), site_url('my-payslips'), site_url('my-training'),
                site_url('my-tasks') . '/', site_url('my-cases') . '/', site_url('my-requests'),
                site_url('my-duties') . '/', site_url('my-expenses') . '/',
                site_url('my-overtime') . '/', site_url('my-wfh') . '/',
                site_url('my-notifications') . '/',
                site_url('my-recognition') . '/',
                site_url('my-timesheets') . '/', site_url('my-tax-certificates'),
                site_url('my-helpdesk') . '/', site_url('my-floating-holidays') . '/',
            ],
            'sections' => $sections,
        ];
    }

    private function group(string $label, string $icon, array $links): array
    {
        return [
            'label' => $label, 'icon' => $icon,
            'open' => in_array(true, array_column($links, 'current'), true),
            'sections' => [['heading' => '', 'icon' => null, 'links' => $links]],
        ];
    }

    private function link(string $route, string $label, string $icon, string $path, bool $descendants = false): array
    {
        return [
            'url' => site_url($route), 'label' => $label, 'icon' => $icon,
            'current' => $path === $route || ($descendants && str_starts_with($path, $route . '/')),
        ];
    }
}
