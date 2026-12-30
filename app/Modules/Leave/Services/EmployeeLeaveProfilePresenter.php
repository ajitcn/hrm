<?php

namespace App\Modules\Leave\Services;

use App\Modules\Leave\Models\LeaveLedgerModel;
use App\Modules\Leave\Models\LeaveRequestDayModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class EmployeeLeaveProfilePresenter
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function prepare(array $employee, bool $draft, string $timezone, ?string $balancesUrl): array
    {
        $today = new DateTimeImmutable('today', new DateTimeZone($timezone));
        $thisYear = (int) $today->format('Y');
        $profile = json_decode($employee['onboarding_profile'] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $joiningYear = LeavePresenter::year(substr($profile['start_date'] ?? '', 0, 4), $thisYear);
        $year = $draft ? $joiningYear : max($thisYear, $joiningYear);
        if ($draft) {
            return $this->plannedOpening($employee, $year, max($today->format('Y-m-d'), $profile['start_date'] ?? ''));
        }

        $allowances = (new LeaveLedgerModel($this->db))->annualAllowance($employee, $year);
        $approved = (new LeaveRequestDayModel($this->db))->approvedDaysByType($employee, $year, $today->format('Y-m-d'));
        $rows = [];
        $allowanceTotal = $takenTotal = $pendingTotal = $availableTotal = 0;
        $hasTrackedBalance = false;
        foreach ((new LeaveBalances($this->db))->overview($employee, $year) as $balance) {
            $id = $balance['id'];
            $allowance = $allowances[$id] ?? [];
            $taken = (int) ($approved[$id]['taken_units'] ?? 0);
            $upcoming = (int) ($approved[$id]['upcoming_units'] ?? 0);
            $tracked = $balance['posted'] !== null;
            if ($balance['archived'] && $allowance === [] && $taken === 0 && $upcoming === 0
                && $balance['pending'] === '0' && ($balance['available'] ?? '0') === '0') {
                continue;
            }
            $allowanceUnits = (int) ($allowance['allowance_units'] ?? 0);
            if ($tracked) {
                $hasTrackedBalance = true;
                $allowanceTotal += $allowanceUnits;
                if (! $balance['archived']) {
                    $availableTotal += $balance['available_units'];
                }
            }
            $takenTotal += $taken;
            $pendingTotal += $balance['pending_units'];
            $rows[] = [
                'name' => $balance['name'], 'archived' => $balance['archived'], 'tracked' => $tracked,
                'metrics' => [
                    ['label' => 'Opening days', 'value' => $tracked ? LeaveBalances::days((int) ($allowance['opening_units'] ?? 0)) : '—'],
                    ['label' => 'Allowance', 'value' => $tracked ? LeaveBalances::days($allowanceUnits) : '—'],
                    ['label' => 'Taken', 'value' => LeaveBalances::days($taken)],
                    ['label' => 'Upcoming approved', 'value' => LeaveBalances::days($upcoming)],
                    ['label' => 'Pending', 'value' => $balance['pending'], 'tone' => $balance['pending'] === '0' ? '' : 'pending'],
                    ['label' => 'Available', 'value' => $balance['available'] ?? '—', 'tone' => $tracked ? 'available' : ''],
                ],
            ];
        }
        return [
            'heading' => "Leave balances · $year", 'year' => $year, 'draft' => false, 'rows' => $rows,
            'description' => 'Allowance uses net posted credits. Available excludes archived types.',
            'totals' => [
                ['label' => 'Total allowance', 'value' => $hasTrackedBalance ? self::dayLabel($allowanceTotal) : '—', 'tone' => 'allowance'],
                ['label' => 'Taken', 'value' => self::dayLabel($takenTotal), 'tone' => 'taken'],
                ['label' => 'Pending', 'value' => self::dayLabel($pendingTotal), 'tone' => 'pending'],
                ['label' => 'Available', 'value' => $hasTrackedBalance ? self::dayLabel($availableTotal) : '—',
                    'tone' => $availableTotal < 0 ? 'overdrawn' : 'available'],
            ],
            'action' => $balancesUrl === null ? null : [
                'label' => 'Employee balances', 'icon' => 'arrow', 'quiet' => true, 'compact' => true,
                'href' => $balancesUrl . '?' . http_build_query(['view' => 'balances', 'employee' => $employee['id'], 'year' => $year]),
            ],
        ];
    }

    private function plannedOpening(array $employee, int $year, string $date): array
    {
        $snapshot = OpeningLeave::decode($employee['opening_leave_snapshot'] ?? null);
        $saved = (new OpeningLeave($this->db))->planned($employee, $snapshot, $date, true)['units'] ?? [];
        $types = (new LeaveTypeModel($this->db))->listForOrganization($employee);
        $rows = [];
        $totalUnits = 0;
        $canSetDays = false;
        foreach ($types as $type) {
            $id = (int) $type['id'];
            $archived = $type['archived_at'] !== null;
            if (! $type['balance_required'] || ($archived && ! isset($saved[$id]))) {
                continue;
            }
            $units = isset($saved[$id]) ? (int) $saved[$id] : null;
            if (! $archived) {
                $totalUnits += $units ?? 0;
                $canSetDays = true;
            }
            $rows[] = [
                'name' => $type['name'],
                'archived' => $archived,
                'days' => $units === null ? null : self::dayLabel($units),
                'willCredit' => ! $archived && $units > 0,
            ];
        }
        return [
            'heading' => "Planned opening leave · $year",
            'draft' => true,
            'description' => 'Credited when the employee’s account is linked.',
            'totals' => [['label' => 'Total planned credit', 'value' => self::dayLabel($totalUnits), 'tone' => 'allowance']],
            'rows' => $rows,
            'canSetDays' => $canSetDays,
        ];
    }

    private static function dayLabel(int $units): string
    {
        return LeaveBalances::days($units) . (abs($units) === 2 ? ' day' : ' days');
    }
}
