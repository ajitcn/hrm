<?php

namespace App\Modules\Leave\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Leave\Models\LeaveHolidayModel;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class LeaveConfiguration
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function createType(array $company, array $scope, int $actor, string $name, bool $tracked, string $openingDays = ''): void
    {
        if ($name === '' || mb_strlen($name) > 80) {
            throw new DomainException('Enter a leave type name of up to 80 characters.');
        }
        $opening = OpeningLeave::units($openingDays);
        if (! $tracked && $opening !== null) {
            throw new DomainException('Enable balance tracking before setting opening leave days.');
        }
        $this->manage($company, $scope, $actor, function (Administration $admin) use ($scope, $actor, $name, $tracked, $opening): void {
            $types = new LeaveTypeModel($this->db);
            $existing = $types->named($scope, $name);
            if ($existing !== null) {
                if ((bool) $existing['balance_required'] === $tracked && $existing['archived_at'] === null
                    && ($existing['opening_units'] === null ? null : (int) $existing['opening_units']) === $opening) {
                    return;
                }
                throw new DomainException('A leave type already uses this name.');
            }
            $id = (int) $types->insert($scope + [
                'name' => $name, 'balance_required' => (int) $tracked, 'opening_units' => $opening, 'created_at' => Administration::now(),
            ]);
            $admin->record($actor, 'leave_type.created', $id, $scope, null, [
                'name' => $name, 'balance_required' => $tracked, 'opening_units' => $opening,
            ]);
        });
    }

    public function saveOpeningDefaults(array $company, array $scope, int $actor, mixed $changes): void
    {
        $this->manage($company, $scope, $actor, function (Administration $admin) use ($scope, $actor, $changes): void {
            $model = new LeaveTypeModel($this->db);
            $types = $model->tracked($scope);
            foreach (OpeningLeave::submittedUnits($types, $changes) as $id => $units) {
                $current = $types[$id]['opening_units'];
                $before = $current === null ? null : (int) $current;
                if ($before !== $units) {
                    $model->setOpeningUnits($scope, (int) $id, $units);
                    $admin->record($actor, 'leave_type.opening_default_updated', (int) $id, $scope,
                        ['opening_units' => $before], ['opening_units' => $units]);
                }
            }
        });
    }

    public function archiveType(array $company, array $scope, int $actor, int $id, bool $archive): void
    {
        $this->manage($company, $scope, $actor, function (Administration $admin) use ($scope, $actor, $id, $archive): void {
            $types = new LeaveTypeModel($this->db);
            $type = $types->findScoped($scope, $id);
            if ($type === null) {
                throw new DomainException('Select a leave type in your organization.');
            }
            if (($type['archived_at'] !== null) !== $archive) {
                $types->archive($scope, $id, $archive ? Administration::now() : null);
                $admin->record($actor, $archive ? 'leave_type.archived' : 'leave_type.restored', $id, $scope,
                    ['archived' => ! $archive], ['archived' => $archive]);
            }
        });
    }

    public function createHoliday(array $company, array $scope, int $actor, int $branch, string $date, string $name): void
    {
        if (! AttendanceDates::validDate($date) || $name === '' || mb_strlen($name) > 100 || $branch < 0) {
            throw new DomainException('Enter a valid holiday date, name and scope.');
        }
        $this->manage($company, $scope, $actor, function (Administration $admin, ?array $branches) use ($scope, $actor, $branch, $date, $name): void {
            AdminAccess::requireBranch($branches, $branch);
            if ($branch !== 0 && (new OrganizationReadModel($this->db))->activeBranch($scope, $branch) === null) {
                throw new DomainException('Select an active branch in your organization.');
            }
            $holidays = new LeaveHolidayModel($this->db);
            $existing = $holidays->activeForArea($scope, $branch, $date);
            if ($existing !== null) {
                if ($existing['name'] === $name) {
                    return;
                }
                throw new DomainException('This date already has a holiday in the selected scope.');
            }
            $this->requireClearDate($scope, $branch, $date);
            $id = (int) $holidays->insert($scope + [
                'work_date' => $date, 'branch_key' => $branch, 'name' => $name,
                'active_slot' => 1, 'created_at' => Administration::now(),
            ]);
            $admin->record($actor, 'leave_holiday.created', $id, $scope + ['branch_id' => $branch ?: null], null,
                ['work_date' => $date, 'name' => $name]);
        }, 'create');
    }

    public function archiveHoliday(array $company, array $scope, int $actor, int $id, string $reason): void
    {
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter a reason for archiving the holiday.');
        }
        $this->manage($company, $scope, $actor, function (Administration $admin, ?array $branches) use ($scope, $actor, $id, $reason): void {
            $holidays = new LeaveHolidayModel($this->db);
            $holiday = $holidays->findScoped($scope, $id, $branches);
            if ($holiday === null) {
                throw new DomainException('Select a holiday in your organization.');
            }
            $branch = (int) $holiday['branch_key'];
            if ($holiday['archived_at'] !== null) {
                return;
            }
            $this->requireClearDate($scope, $branch, $holiday['work_date']);
            $holidays->archive($scope, $id, Administration::now());
            $admin->record($actor, 'leave_holiday.archived', $id, $scope + ['branch_id' => $branch ?: null],
                ['active' => true, 'work_date' => $holiday['work_date']], ['active' => false, 'reason' => $reason]);
        }, 'archive');
    }

    private function requireClearDate(array $scope, int $branch, string $date): void
    {
        if ((new LeaveRequestModel($this->db))->approvedAcross($scope, $branch, $date)) {
            throw new DomainException('Approved leave uses this date. Resolve that leave before changing the calendar.');
        }
    }

    private function manage(array $company, array $scope, int $actor, callable $callback, ?string $calendarAction = null): void
    {
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $company, $scope, $actor, $callback, $calendarAction): void {
            (new OrganizationReadModel($this->db))->lock($scope);
            $access = new LeaveReviewAccess($this->db, $company, $actor);
            if ($calendarAction === null) {
                $access->requireManagement();
                $callback($admin);
                return;
            }
            $callback($admin, $access->calendarBranches($calendarAction));
        });
    }
}
