<?php

declare(strict_types=1);

namespace App\Modules\Leave\Controllers;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Leave\Models\LeavePolicyModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Leave\Services\LeaveBalances;
use App\Modules\Leave\Services\LeavePolicySettings;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class LeavePolicyController extends LeaveController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions] = $this->authorizeManagement($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $policies = array_column((new OrganizationReadModel($db))->catalog($scope, 'leave'), 'name', 'id');
        $policy = $this->request->getGet('policy') ?? array_key_first($policies);
        if ($policy !== null && (!is_scalar($policy) || !isset($policies[$policy]))) {
            return $this->denied();
        }
        $policy = (int) $policy;
        $today = (new DateTimeImmutable('today', new DateTimeZone($org['timezone'])))->format('Y-m-d');
        $date = $this->request->getGet('date') ?? $today;
        if (!is_string($date) || !AttendanceDates::validDate($date)) {
            return $this->denied();
        }
        $path = "organization/$companyId/leave/policies";
        $revision = (new LeavePolicyModel($db))->revision($scope, $policy, $date);
        $settings = $revision['settings'] ?? [];
        $rows = [];
        foreach ((new LeaveTypeModel($db))->listForOrganization($scope, true) as $type) {
            $id = (int) $type['id'];
            $rules = $settings['types'][$id] ?? [];
            $fields = [];
            foreach (LeavePolicySettings::OPTIONS as $kind => $options) {
                $balance = $kind === 'accrual' || $kind === 'carry';
                if ($balance && !$type['balance_required']) {
                    continue;
                }
                $mode = ($balance ? ($rules[$kind]['mode'] ?? null) : ($rules[$kind] ?? null)) ?? 'inherit';
                $days = isset($rules[$kind]['units']) ? LeaveBalances::days($rules[$kind]['units']) : '';
                $fields[] = compact('kind', 'options', 'mode', 'days', 'balance') + [
                    'label' => ['access' => 'Eligibility', 'probation' => 'During probation', 'accrual' => 'Entitlement', 'carry' => 'Carry-forward'][$kind],
                    'description' => $options[$mode] . ($days === '' ? '' : " · $days days"),
                ];
            }
            $rows[] = ['id' => $id, 'name' => $type['name'], 'fields' => $fields, 'tracked' => (bool) $type['balance_required']];
        }
        $ready = $db->tableExists('hr_leave_policy_versions');
        $editable = $policy && $date >= $today && $ready;
        return $this->leavePage($org, $permissions, 'org_leave_policies',
            compact('policy', 'policies', 'date', 'path', 'revision', 'settings', 'rows', 'editable', 'companyId', 'ready') + [
                'pageTitle' => 'Leave policy rules', 'pageDescription' => 'Set exceptions to leave defaults for assigned employees.',
                'primaryRecordAction' => $editable ? ['label' => 'Edit policy rules', 'href' => '#policy-editor', 'editor' => true, 'icon' => 'edit'] : null,
            ]);
    }

    public function save(int $companyId, int $policy)
    {
        try {
            [$org, $scope] = $this->authorizeManagement($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $input = $this->request->getPost();
        $date = $input['effective_date'] ?? '';
        $url = site_url("organization/$companyId/leave/policies") . '?' . http_build_query(['policy' => $policy, 'date' => is_string($date) ? $date : '']);
        return $this->leaveChange($url, function () use ($org, $scope, $policy, $input): string {
            (new LeavePolicySettings(db_connect()))->save($org, $scope, (int) auth()->id(), $policy, $input);
            return 'Leave policy saved. Assigned employees follow these rules from the effective date.';
        });
    }
}
