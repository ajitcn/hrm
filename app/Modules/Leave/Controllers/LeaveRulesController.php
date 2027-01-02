<?php

namespace App\Modules\Leave\Controllers;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Leave\Models\LeaveRuleModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Leave\Services\LeaveRouting;
use App\Modules\Leave\Services\LeaveRules;
use App\Modules\Leave\Services\LeaveBalances;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class LeaveRulesController extends LeaveController
{
    private const LABELS = ['accrual' => 'Accrual & renewal', 'carry' => 'Carry-forward', 'comp_off' => 'Comp-off', 'routing' => 'Approval routing'];

    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions] = $this->authorizeManagement($companyId);
            $kind = $this->request->getGet('kind') ?? 'accrual';
            $branchId = LeaveRules::integer($this->request->getGet('branch') ?? 0, 0, PHP_INT_MAX);
            $typeId = LeaveRules::integer($this->request->getGet('type_id') ?? 0, 0, PHP_INT_MAX);
            if (! is_string($kind) || ! isset(self::LABELS[$kind])) {
                return $this->denied();
            }
            $db = db_connect();
            $organizations = new OrganizationReadModel($db);
            $branch = $branchId === 0 ? null : ($organizations->activeBranch($scope, $branchId) ?? throw new DomainException());
        } catch (DomainException) {
            return $this->denied();
        }
        $types = (new LeaveTypeModel($db))->listForOrganization($scope, true);
        $types = array_column(array_filter($types, static fn (array $type): bool => $kind === 'routing' || (bool) $type['balance_required']), 'name', 'id');
        $defaultTypeId = (int) array_key_first($types);
        $typeId = $typeId ?: $defaultTypeId;
        if ($typeId && ! isset($types[$typeId])) {
            return $this->denied();
        }
        $today = (new DateTimeImmutable('now', new DateTimeZone($branch['timezone'] ?? $org['timezone'])))->format('Y-m-d');
        $date = $this->request->getGet('effective_date');
        $date = is_string($date) && AttendanceDates::validDate($date) ? $date : $today;
        $model = new LeaveRuleModel($db);
        $own = $model->effective($scope, $branchId ?: null, $typeId, $kind, $date, true);
        $settings = $own['settings'] ?? [];
        $mode = $settings['mode'] ?? ($branchId === 0 ? array_key_first(LeaveRules::MODES[$kind]) : 'inherit');
        $modeOptions = ($branchId === 0 ? [] : ['inherit' => 'Inherit organization rule']) + LeaveRules::MODES[$kind];
        $effective = $mode === 'inherit' ? $model->effective($scope, null, $typeId, $kind, $date) : $own;
        $effectiveSettings = $effective['settings'] ?? [];
        $effectiveMode = $effectiveSettings['mode'] ?? array_key_first(LeaveRules::MODES[$kind]);
        if ($kind === 'routing' && config('Approvals')->singleLevel) {
            unset($modeOptions['two_stage']);
            $mode = LeaveRules::submissionMode($mode);
            $effectiveMode = LeaveRules::submissionMode($effectiveMode);
            if ($effectiveMode === 'standard') {
                unset($effectiveSettings['reviewer_id']);
            }
        }
        $source = match (true) {
            $effective === null => 'System default',
            $mode === 'inherit' => 'Inherited from organization',
            $branchId !== 0 => 'Branch override',
            default => 'Organization rule',
        };
        $branches = array_column(array_filter($organizations->branches($scope), static fn (array $row): bool => $row['archived_at'] === null), 'name', 'id');
        $reviewers = [];
        if ($kind === 'routing') {
            $grants = $organizations->grants($scope)->where('g.revoked_at', null)->orderBy('email')->get()->getResultArray();
            $reviewers = (new LeaveRouting($db))->reviewerOptions($org, $grants, [$branchId]);
        }
        $path = "organization/$companyId/leave/rules";
        $links = [];
        foreach (self::LABELS as $key => $label) {
            $links[] = ['label' => $label, 'url' => site_url($path) . '?' . http_build_query(['kind' => $key]), 'current' => $key === $kind];
        }
        $history = [];
        foreach ($model->forOrganization($scope) as $row) {
            if ($row['kind'] !== $kind) {
                continue;
            }
            $saved = json_decode($row['settings'], true, flags: JSON_THROW_ON_ERROR);
            $available = isset($types[$row['type_id']]) && ($row['branch_id'] === null || isset($branches[$row['branch_id']]));
            $history[] = [
                'name' => $row['type_name'],
                'cells' => [
                    $row['branch_name'] ?? 'Whole organization',
                    $saved['mode'] === 'inherit' ? 'Inherit organization rule' : LeaveRules::MODES[$kind][$saved['mode']],
                    ['date' => $row['effective_date']],
                ],
                'actions' => $available ? [[
                    'label' => 'View revision',
                    'href' => site_url($path) . '?' . http_build_query([
                        'kind' => $kind, 'branch' => $row['branch_id'] ?? 0, 'type_id' => $row['type_id'], 'effective_date' => $row['effective_date'],
                    ]),
                    'quiet' => true, 'compact' => true,
                ]] : [],
            ];
        }
        $days = isset($settings['units']) ? LeaveBalances::days($settings['units']) : '';
        $ruleSummary = [
            'Effective rule' => LeaveRules::MODES[$kind][$effectiveMode],
            'Rule source' => $source,
        ];
        if ($kind === 'routing' && isset($effectiveSettings['reviewer_id'])) {
            $ruleSummary['Reviewer'] = $reviewers[$effectiveSettings['reviewer_id']] ?? 'Unavailable for this scope';
        }
        if (! empty($effectiveSettings['escalation_hours'])) {
            $ruleSummary['Escalate after'] = $effectiveSettings['escalation_hours'] . ' hours';
            $ruleSummary['Escalation reviewer'] = $reviewers[$effectiveSettings['escalation_user_id'] ?? 0] ?? 'Unavailable';
        }
        if (isset($effectiveSettings['units'])) {
            $ruleSummary[$kind === 'carry' ? 'Maximum days to carry' : 'Days to credit'] = LeaveBalances::days($effectiveSettings['units']);
        }
        if (isset($effectiveSettings['minutes'])) {
            $ruleSummary['Minimum net work'] = $effectiveSettings['minutes'] . ' min';
        }
        if (isset($effectiveSettings['expiry_days'])) {
            $ruleSummary['Rolling expiry'] = $effectiveSettings['expiry_days'] . ' days';
        }
        if (in_array($kind, ['accrual', 'carry'], true)) {
            $ruleSummary[$kind === 'carry' ? 'Scheduled year close' : 'Scheduled posting'] = empty($effectiveSettings['scheduled']) ? 'Off' : 'On';
        }
        $scopeContext = [
            'Scope' => $branch === null ? 'Whole organization' : plain_label($branch['name']),
            'Leave type' => $types[$typeId] ?? '',
            'Settings on' => display_date($date),
        ];
        return $this->leavePage($org, $permissions, 'org_leave_rules', compact(
            'path', 'kind', 'branchId', 'typeId', 'types', 'date', 'today', 'mode', 'modeOptions', 'branches', 'reviewers', 'settings', 'links',
            'ruleSummary', 'days', 'scopeContext',
        ) + ['singleLevel' => config('Approvals')->singleLevel, 'revision' => (int) ($own['id'] ?? 0), 'label' => self::LABELS[$kind],
            'activeFilterCount' => (int) ($branchId !== 0) + (int) ($typeId !== $defaultTypeId) + (int) ($date !== $today),
            'filterContext' => implode(' · ', array_filter($scopeContext)),
            'resetUrl' => site_url($path) . '?' . http_build_query(['kind' => $kind]),
            'primaryRecordAction' => $types !== [] && $date >= $today
                ? ['label' => 'Edit rule', 'href' => '#leave-rule-editor', 'editor' => true, 'icon' => 'edit'] : null,
            'historyCollection' => [
                'key' => 'leave-rule-revisions', 'heading' => 'Recent revisions', 'nameColumn' => 'Leave type',
                'columns' => ['Scope', 'Rule', 'Effective date'], 'rows' => $history,
                'meta' => count($history) . (count($history) === 1 ? ' revision' : ' revisions'),
                'empty' => 'No saved revisions.',
                'readOnly' => array_filter(array_column($history, 'actions')) === [],
            ],
        ]);
    }

    public function save(int $companyId)
    {
        try {
            [$org, $scope] = $this->authorizeManagement($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $query = [];
        foreach (['kind', 'branch', 'type_id', 'effective_date'] as $field) {
            $query[$field] = $this->input($field);
        }
        return $this->leaveChange(site_url("organization/$companyId/leave/rules") . '?' . http_build_query($query), function () use ($org, $scope): string {
            (new LeaveRules(db_connect()))->save($org, $scope, (int) auth()->id(), $this->request->getPost(), new DateTimeImmutable());
            return 'Leave rule saved.';
        });
    }
}
