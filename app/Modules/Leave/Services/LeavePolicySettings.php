<?php

declare(strict_types=1);

namespace App\Modules\Leave\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Leave\Models\LeavePolicyModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use CodeIgniter\Database\BaseConnection;

final class LeavePolicySettings
{
    public const OPTIONS = [
        'access' => ['inherit' => 'Use leave defaults', 'allow' => 'Eligible', 'deny' => 'Not eligible'],
        'probation' => ['inherit' => 'Use leave defaults', 'allow' => 'Eligible', 'deny' => 'Not eligible'],
        'accrual' => ['inherit' => 'Use balance rules', 'annual' => 'Annual grant', 'monthly' => 'Monthly accrual', 'disabled' => 'No grant'],
        'carry' => ['inherit' => 'Use balance rules', 'capped' => 'Carry up to cap', 'expire' => 'Expire unused', 'disabled' => 'No year close'],
    ];

    public function __construct(private BaseConnection $db)
    {
    }

    public function save(array $company, array $scope, int $actor, int $policy, array $input): void
    {
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $company, $scope, $actor, $policy, $input): void {
            $orgs = new OrganizationReadModel($this->db);
            $orgs->lock($scope);
            (new LeaveReviewAccess($this->db, $company, $actor))->requireManagement();
            $date = $input['effective_date'] ?? '';
            $today = (new DateTimeImmutable('today', new DateTimeZone($company['timezone'])))->format('Y-m-d');
            if (!is_string($date) || !AttendanceDates::validDate($date) || $date < $today
                || !isset(array_column($orgs->catalog($scope, 'leave'), null, 'id')[$policy])) {
                throw new DomainException('Choose an organization leave policy and a date from today onwards.');
            }
            $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
            LeaveRules::requireReason($reason);
            $model = new LeavePolicyModel($this->db);
            $previous = $model->revision($scope, $policy, $date);
            $settings = $this->validate($scope, $input);
            if (($previous['effective_date'] ?? null) === $date && $previous['settings'] === $settings) {
                return;
            }
            if ((int) ($previous['id'] ?? 0) !== LeaveRules::integer($input['revision'] ?? null, 0, PHP_INT_MAX)) {
                throw new DomainException('The policy changed. Reload it before saving.');
            }
            $json = json_encode($settings, JSON_THROW_ON_ERROR);
            if (strlen($json) > 65000) {
                throw new DomainException('The policy exceeds the supported size.');
            }
            $id = $model->insert($scope + [
                'policy_id' => $policy, 'effective_date' => $date, 'settings' => $json,
                'actor_id' => $actor, 'created_at' => Administration::now(),
            ]);
            $admin->record($actor, 'leave_policy.configured', (int) $id, $scope, $previous['settings'] ?? null,
                ['policy_id' => $policy, 'effective_date' => $date, 'settings' => $settings, 'reason' => $reason]);
        });
    }

    private function validate(array $scope, array $input): array
    {
        $types = array_column((new LeaveTypeModel($this->db))->listForOrganization($scope, true), null, 'id');
        $rows = $input['types'] ?? [];
        if (!is_array($rows) || array_diff_key($rows, $types) || array_diff_key($types, $rows)) {
            throw new DomainException('Leave types changed. Reload and review the active types.');
        }
        $settings = ['types' => []];
        foreach (['max_leave_days', 'floating_holiday_limit'] as $field) {
            if (($input[$field] ?? '') !== '') {
                $settings[$field] = LeaveRules::integer($input[$field], 0, 366);
            }
        }
        foreach ($types as $id => $type) {
            $row = $rows[$id];
            $rules = [];
            foreach (self::OPTIONS as $kind => $choices) {
                $balance = in_array($kind, ['accrual', 'carry'], true);
                if ($balance && !$type['balance_required']) {
                    continue;
                }
                $mode = $row[$kind] ?? null;
                if (!is_string($mode) || !isset($choices[$mode])) {
                    throw new DomainException('Choose a valid rule for each active leave type.');
                }
                if ($mode === 'inherit') {
                    continue;
                }
                if (!$balance) {
                    $rules[$kind] = $mode;
                    continue;
                }
                $rules[$kind] = ['mode' => $mode];
                if (in_array($mode, ['annual', 'monthly', 'capped'], true)) {
                    $units = OpeningLeave::units($row[$kind . '_days'] ?? '');
                    if (!$units || $units > 732) {
                        throw new DomainException('Enter 0.5 to 366 days for each grant or carry limit.');
                    }
                    $rules[$kind]['units'] = $units;
                }
            }
            if (($rules['access'] ?? '') === 'deny') {
                $rules = ['access' => 'deny'];
            }
            if ($rules !== []) {
                $settings['types'][$id] = $rules;
            }
        }
        return $settings;
    }
}
