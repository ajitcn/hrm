<?php

namespace App\Modules\Communications\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Communications\Models\AnnouncementModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class Announcements
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function publish(array $scope, string $zone, int $actor, array $form, ?array $branches = null): void
    {
        $title = WorkInput::text($form['title'] ?? null, 3, 120, 'Enter a title of 3 to 120 characters.');
        $message = WorkInput::text($form['message'] ?? null, 3, 2000, 'Enter an announcement of 3 to 2,000 characters.');
        $key = $form['request_key'] ?? null;
        $policy = ($form['requires_ack'] ?? null) === '1';
        $policyReady = $this->db->fieldExists('requires_ack', 'hr_announcements');
        if ($policy && ! $policyReady) {
            throw new DomainException('Apply the workspace migration before publishing a policy.');
        }
        if (! is_string($key) || preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1) {
            throw new DomainException('Reload the announcement form before submitting.');
        }
        $branch = ($form['branch_id'] ?? '') === '' ? null : WorkInput::id($form['branch_id'], 'Select an available branch.');
        AdminAccess::requireBranch($branches, $branch ?? 0);
        $department = ($form['department_id'] ?? '') === '' ? null : WorkInput::id($form['department_id'], 'Select an available department.');
        $schedule = WorkInput::text($form['schedule'] ?? '', 0, 16, 'Choose a valid publication date and time.');
        $time = $schedule === '' ? Administration::now()
            : (new DateTimeImmutable(AttendanceDates::utc($schedule, $zone)))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $actor, $title, $message, $branch, $department, $time, $key, $schedule, $policy, $policyReady, $admin): void {
            $organizations = new OrganizationReadModel($this->db);
            $organizations->lock($scope);
            if ($branch !== null && $organizations->activeBranch($scope, $branch) === null) {
                throw new DomainException('Select an active branch in this organization.');
            }
            $departments = $department === null ? [] : $organizations->catalog($scope, 'department');
            if ($department !== null && ! in_array($department, array_map('intval', array_column($departments, 'id')), true)) {
                throw new DomainException('Select a department in this organization.');
            }
            $model = new AnnouncementModel($this->db);
            $existing = $model->existing($scope, $actor, $key);
            if ($existing !== null) {
                if ($title === $existing['title'] && $message === $existing['message']
                    && (int) $branch === (int) $existing['branch_id'] && (int) $department === (int) $existing['department_id']
                    && (bool) ($existing['requires_ack'] ?? false) === $policy
                    && ($schedule === '' || $existing['publish_at'] === $time)) {
                    return;
                }
                throw new DomainException('Open a new announcement form before changing this submission.');
            }
            $id = $model->add($scope + [
                'branch_id' => $branch, 'department_id' => $department, 'title' => $title, 'message' => $message,
                'publish_at' => $time, 'actor_id' => $actor, 'request_key' => $key,
            ] + ($policyReady ? ['requires_ack' => (int) $policy] : []));
            $admin->record($actor, 'announcement.published', $id, $scope + ['branch_id' => $branch], null,
                ['department_id' => $department, 'publish_at' => $time, 'requires_ack' => $policy]);
        });
    }

    public function archive(array $scope, int $actor, int $id, mixed $input, ?array $branches = null): void
    {
        $reason = WorkInput::text($input, 3, 120, 'Enter an archive reason of 3 to 120 characters.');
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $actor, $id, $reason, $admin, $branches): void {
            (new OrganizationReadModel($this->db))->lock($scope);
            $time = Administration::now();
            $announcements = new AnnouncementModel($this->db);
            $before = $announcements->published($scope, $branches)->where('hr_announcements.id', $id)->get()->getRowArray();
            if ($before === null || ! $announcements->archive($scope, $id, $time, $branches)) {
                throw new DomainException('This announcement is unavailable or already archived.');
            }
            $admin->record($actor, 'announcement.archived', $id, $scope + ['branch_id' => $before['branch_id']], null, ['reason' => $reason, 'archive_at' => $time]);
        });
    }

    public function markRead(array $employee, int $actor, int $id, bool $confirmedPolicy = false): void
    {
        (new Administration($this->db))->write(function () use ($employee, $actor, $id, $confirmedPolicy): void {
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($employee, (int) $employee['id']);
            $current = $employees->activeForAccount($actor);
            if ($current === null || (int) $current['id'] !== (int) $employee['id']) {
                throw new DomainException('Employee access denied.');
            }
            $now = Administration::now();
            $notices = new AnnouncementModel($this->db);
            $notice = $notices->audience($current, $now)->where('hr_announcements.id', $id)->get()->getRowArray();
            if ($notice === null || (! empty($notice['requires_ack']) && ! $confirmedPolicy)) {
                throw new DomainException('This notification is unavailable.');
            }
            $notices->acknowledge($current, $id, $now);
        });
    }
}
