<?php

namespace App\Modules\Employees\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeAssetModel;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeOffboardingModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\ExitSettlementModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeOffboarding
{
    public const ASSET_CLEARANCE = 2;
    public const CLEARANCE = [1 => 'Work handover', self::ASSET_CLEARANCE => 'Company assets returned', 4 => 'Access handover reviewed'];
    public const COMPLETE_CLEARANCE = 7;

    public function __construct(private BaseConnection $db)
    {
    }

    public function change(array $scope, int $id, int $actor, array $input, bool $canSettle, ?array $branches = null): void
    {
        $reason = trim($input['reason']);
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter a reason of up to 200 characters.');
        }

        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $id, $actor, $input, $canSettle, $admin, $reason, $branches): void {
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, $id);
            $employee = $employees->requireInOrganization($scope, $id, branches: $branches);
            if ((int) $employee['user_id'] === $actor) {
                throw new DomainException('Ask another administrator to manage your offboarding.');
            }

            $model = new EmployeeOffboardingModel($this->db);
            $history = new EmployeeHistoryModel($this->db);
            $case = $model->latest($employee);
            if (($case === null ? 0 : (int) $case['revision']) !== $input['revision']
                || (int) ($case['id'] ?? 0) !== $input['case']) {
                throw new DomainException('The offboarding record changed. Reopen it before saving.');
            }
            $branch = $admin->scope((int) $employee['company_id'], (int) $employee['branch_id']);
            $branchRecord = $admin->row('hr_branches', (int) $branch['branch_id']);
            $today = (new DateTimeImmutable('today', new DateTimeZone($branchRecord['timezone'])))->format('Y-m-d');
            $action = $input['action'];

            if ($action === 'notice') {
                if (! $employee['active'] || $history->hasExited($employee)
                    || ($case['state'] ?? '') === 'notice' || (($case['state'] ?? '') === 'exited' && $case['settlement'] !== 'closed')) {
                    throw new DomainException('Complete or withdraw the existing case before recording a new resignation.');
                }
                $changes = $this->dates($employee, $input, $today);
                $caseId = $model->createNotice($employee, $changes);
            } else {
                if ($case === null) {
                    throw new DomainException('Record a resignation first.');
                }
                $caseId = (int) $case['id'];
                $changes = $this->changes($employee, $case, $input, $today, $canSettle);
                $model->revise($employee, $case, $changes);
            }

            $safeChanges = array_diff_key($changes, ['settlement_reference' => true]);
            $safeBefore = $case === null ? null : array_intersect_key($case, $safeChanges);
            $admin->record($actor, 'employee_offboarding.' . $action, $caseId, $employee, $safeBefore, $safeChanges + ['employee_id' => $id, 'reason' => $reason]);
            $history->append($employee, $actor, 'offboarding_' . $action, $today, ['reason' => $reason]);
        });
    }

    private function changes(array $employee, array $case, array $input, string $today, bool $canSettle): array
    {
        if ($input['action'] === 'settlement') {
            if ((new ExitSettlementModel($this->db))->history($employee, (int) $case['id']) !== []) {
                throw new DomainException('Complete the approved exit settlement workpaper before closing this case.');
            }
            $value = $input['settlement'];
            $reference = $input['reference'];
            if (! $canSettle || $case['state'] !== 'exited' || $case['settlement'] === 'closed'
                || ! in_array($value, ['in_review', 'closed'], true)) {
                throw new DomainException('Settlement updates require Payroll Inputs access and a completed exit.');
            }
            if ($value === 'closed' && ($reference === '' || mb_strlen($reference) > 80)) {
                throw new DomainException('Enter the approved settlement reference.');
            }
            return ['settlement' => $value, 'settlement_reference' => $value === 'closed' ? $reference : null];
        }

        if ($case['state'] !== 'notice') {
            throw new DomainException('Only an open resignation can be changed.');
        }
        if ($input['action'] === 'withdraw') {
            return ['state' => 'withdrawn'];
        }
        if ($input['action'] !== 'review') {
            throw new DomainException('Choose a valid offboarding action.');
        }

        $clearance = 0;
        foreach (self::CLEARANCE as $flag => $label) {
            if (in_array((string) $flag, $input['clearance'], true)) {
                $clearance |= $flag;
            }
        }
        if (($clearance & self::ASSET_CLEARANCE) !== 0 && (new EmployeeAssetModel($this->db))->hasOutstanding($employee)) {
            throw new DomainException('Record all assigned asset returns before completing asset clearance.');
        }
        return $this->dates($employee, $input, $today) + ['clearance' => $clearance];
    }

    private function dates(array $employee, array $input, string $today): array
    {
        $resigned = $input['resigned_on'];
        $lastDay = $input['last_working_day'];
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        if (! AttendanceDates::validDate($resigned) || ! AttendanceDates::validDate($lastDay)
            || $resigned > $today || $lastDay < $resigned || $resigned < ($profile['start_date'] ?? '')) {
            throw new DomainException('Enter a resignation date within employment and a last working day on or after that date.');
        }
        return ['resigned_on' => $resigned, 'last_working_day' => $lastDay];
    }
}
