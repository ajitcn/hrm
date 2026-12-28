<?php

namespace App\Modules\Leave\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Leave\Models\CalendarEventModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class CalendarEvents
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function save(
        array $org, array $scope, int $actor, int $branch, string $date, string $name, string $description, ?int $id, int $revision, string $key,
    ): void {
        if (! AttendanceDates::validDate($date) || $name === '' || mb_strlen($name) > 100 || mb_strlen($description) > 500 || $branch < 0) {
            throw new DomainException('Enter a valid event date, title, and scope, with up to 500 characters of details.');
        }
        if ($id === null && preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1) {
            throw new DomainException('Reload the calendar before adding an event.');
        }
        $this->manage($org, $scope, $actor, $id === null ? 'create' : 'update', function (Administration $admin, OrganizationReadModel $organizations, ?array $branches) use (
            $scope, $actor, $branch, $date, $name, $description, $id, $revision, $key,
        ): void {
            AdminAccess::requireBranch($branches, $branch);
            $events = new CalendarEventModel($this->db);
            if ($id === null && $events->createdWithKey($scope, $actor, $key)) {
                return;
            }
            if ($branch !== 0 && $organizations->activeBranch($scope, $branch) === null) {
                throw new DomainException('Select an active branch in your organization.');
            }
            $values = ['branch_id' => $branch ?: null, 'event_date' => $date, 'name' => $name, 'description' => $description];
            $auditScope = $scope + ['branch_id' => $values['branch_id']];
            if ($id === null) {
                $newId = $events->addEvent($scope + $values + [
                    'created_by' => $actor, 'created_at' => Administration::now(), 'request_key' => $key,
                ]);
                $admin->record($actor, 'calendar_event.created', $newId, $auditScope, null, $this->auditValues($values) + ['revision' => 1]);
                return;
            }
            $before = $events->findScoped($scope, $id, $branches);
            if ($before === null) {
                throw new DomainException('This event is unavailable.');
            }
            if (! $events->revise($scope, $id, $revision, $values)) {
                throw new DomainException('This event changed or is unavailable. Reload the calendar before editing.');
            }
            $admin->record($actor, 'calendar_event.updated', $id, $auditScope, $this->auditValues($before) + ['revision' => $revision],
                $this->auditValues($values) + [
                    'revision' => $revision + 1, 'name_changed' => $before['name'] !== $name, 'details_changed' => $before['description'] !== $description,
                ]);
        });
    }

    public function archive(array $org, array $scope, int $actor, int $id, int $revision, string $reason): void
    {
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter a reason for archiving the event.');
        }
        $this->manage($org, $scope, $actor, 'archive', function (Administration $admin, OrganizationReadModel $organizations, ?array $branches) use ($scope, $actor, $id, $revision, $reason): void {
            $events = new CalendarEventModel($this->db);
            $row = $events->findScoped($scope, $id, $branches);
            if ($row === null) {
                throw new DomainException('Select an event in your organization.');
            }
            if ($row['archived_at'] !== null) {
                return;
            }
            if (! $events->revise($scope, $id, $revision, ['archived_at' => Administration::now()])) {
                throw new DomainException('This event changed. Reload the calendar before archiving.');
            }
            $admin->record($actor, 'calendar_event.archived', $id, $scope + ['branch_id' => $row['branch_id']],
                $this->auditValues($row), ['archived' => true, 'reason' => $reason],
            );
        });
    }

    private function manage(array $org, array $scope, int $actor, string $action, callable $change): void
    {
        $admin = new Administration($this->db);
        $admin->write(function () use ($org, $scope, $actor, $action, $change, $admin): void {
            $organizations = new OrganizationReadModel($this->db);
            $organizations->lock($scope);
            $branches = (new LeaveReviewAccess($this->db, $org, $actor))->calendarBranches($action);
            $change($admin, $organizations, $branches);
        });
    }

    private function auditValues(array $row): array
    {
        return ['work_date' => $row['event_date'], 'branch_id' => $row['branch_id']];
    }
}
