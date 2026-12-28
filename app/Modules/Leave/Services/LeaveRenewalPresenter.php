<?php

namespace App\Modules\Leave\Services;

use App\Modules\Leave\Models\LeaveRuleModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class LeaveRenewalPresenter
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function prepare(array $company, array $scope, array $types): array
    {
        $path = 'organization/' . $company['id'] . '/leave';
        $date = (new DateTimeImmutable('now', new DateTimeZone($company['timezone'])))->format('Y-m-d');
        $model = new LeaveRuleModel($this->db);
        $rows = [];
        foreach ($types as $id => $type) {
            $accrual = $model->effective($scope, null, $id, 'accrual', $date)['settings'] ?? [];
            $carry = $model->effective($scope, null, $id, 'carry', $date)['settings'] ?? [];
            $rows[] = [
                'name' => $type['name'],
                'cells' => [$this->label('accrual', $accrual), $this->label('carry', $carry)],
                'actions' => [
                    ['label' => 'Configure renewal', 'icon' => 'calendar', 'href' => $this->ruleUrl($path, 'accrual', $id)],
                    ['label' => 'Configure carry-forward', 'icon' => 'edit', 'href' => $this->ruleUrl($path, 'carry', $id)],
                ],
            ];
        }
        return [
            'collection' => [
                'key' => 'settings-leave-renewal', 'heading' => 'Leave renewal and carry-forward',
                'meta' => 'Current organization rules · ' . display_date($date),
                'nameColumn' => 'Leave type', 'columns' => ['Renewal or accrual', 'Year close'],
                'rows' => $rows, 'responsiveRows' => true, 'empty' => 'Add a balance-tracked leave type to configure renewal.',
            ],
            'actions' => [
                ['label' => 'Comp-off and expiry', 'href' => $this->ruleUrl($path, 'comp_off')],
                ['label' => 'Approval routing', 'href' => $this->ruleUrl($path, 'routing')],
                ['label' => 'Manual leave credits', 'href' => site_url($path . '/credits')],
            ],
        ];
    }

    private function ruleUrl(string $path, string $kind, ?int $id = null): string
    {
        $query = ['kind' => $kind] + ($id === null ? [] : ['type_id' => $id]);
        return site_url($path . '/rules') . '?' . http_build_query($query) . ($id === null ? '' : '#leave-rule-editor');
    }

    private function label(string $kind, array $settings): string
    {
        $mode = $settings['mode'] ?? 'disabled';
        $label = LeaveRules::MODES[$kind][$mode];
        if ($mode === 'disabled') {
            return $label;
        }
        if (isset($settings['units'])) {
            $label .= ' · ' . LeaveBalances::days((int) $settings['units']) . ' days';
        }
        return $label . (empty($settings['scheduled']) ? ' · Manual' : ' · Automatic');
    }
}
