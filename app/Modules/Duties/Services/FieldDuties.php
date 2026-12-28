<?php

namespace App\Modules\Duties\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Duties\Models\FieldDutyEventModel;
use App\Modules\Duties\Models\FieldDutyModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeWorkBranchModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class FieldDuties
{
    public const KINDS = ['visit' => 'Branch visit', 'field' => 'Field duty', 'outstation' => 'Outstation duty'];
    public const STATUSES = [
        'pending' => 'Awaiting approval', 'approved' => 'Approved', 'started' => 'In transit',
        'arrived' => 'Arrived', 'completed' => 'Work completed', 'returned' => 'Returned',
        'declined' => 'Declined', 'cancelled' => 'Cancelled',
    ];
    private const ACTIONS = [
        'approve' => ['pending', 'approved', 'Approve duty'],
        'decline' => ['pending', 'declined', 'Decline duty'],
        'start' => ['approved', 'started', 'Start travel'],
        'arrive' => ['started', 'arrived', 'Record arrival'],
        'complete' => ['arrived', 'completed', 'Record work completion'],
        'return' => ['completed', 'returned', 'Record return'],
    ];

    private FieldDutyModel $duties;
    private EmployeeModel $employees;
    private FieldDutyEventModel $events;
    private Administration $admin;

    public function __construct(private BaseConnection $db)
    {
        $this->duties = new FieldDutyModel($db);
        $this->employees = new EmployeeModel($db);
        $this->events = new FieldDutyEventModel($db);
        $this->admin = new Administration($db);
    }

    public function submit(array $scope, ?array $branches, int $actor, ?int $owner, array $form): int
    {
        $employeeId = $owner ?? WorkInput::id($form['employee_id'] ?? null, 'Select an active employee.');
        $key = $form['request_key'] ?? null;
        if (! is_string($key) || preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1) {
            throw new DomainException('Reload the duty form before submitting.');
        }
        $fields = $this->fields($form);
        return $this->admin->write(function () use ($scope, $branches, $actor, $owner, $employeeId, $key, $fields): int {
            $employee = $this->activeEmployee($scope, $employeeId);
            $home = (int) $employee['branch_id'];
            if (($owner !== null) !== ((int) $employee['user_id'] === $actor)
                || ($branches !== null && ! in_array($home, $branches, true))) {
                throw new DomainException('Select an employee in your duty scope.');
            }
            $existing = $this->duties->byRequest($scope, $actor, $key);
            $fingerprint = hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));
            if ($existing !== null) {
                if ((int) $existing['employee_id'] === $employeeId && hash_equals($existing['request_hash'], $fingerprint)) {
                    return (int) $existing['id'];
                }
                throw new DomainException('Open a new form to submit a different duty.');
            }
            if ($owner !== null && $fields['work_branch_id'] !== null) {
                $known = (new EmployeeWorkBranchModel($this->db))->usable($employee, $fields['starts_on']);
                if ($fields['work_branch_id'] !== $home && ! isset($known[$fields['work_branch_id']])) {
                    throw new DomainException('Enter the requested branch as the destination so a reviewer can confirm it.');
                }
            }
            $this->requireBranch($scope, $branches, $fields['work_branch_id']);
            if ($fields['starts_on'] < (new DateTimeImmutable('now', new DateTimeZone($employee['timezone'])))->format('Y-m-d')) {
                throw new DomainException('Choose today or a future start date.');
            }
            $record = array_intersect_key($scope, array_flip(['tenant_id', 'company_id'])) + $fields + [
                'employee_id' => $employeeId, 'home_branch_id' => $home, 'timezone' => $employee['timezone'],
                'created_by' => $actor, 'request_key' => $key, 'request_hash' => $fingerprint, 'status' => 'pending', 'revision' => 1,
            ];
            $record['id'] = $this->duties->add($record);
            $this->append($record, $actor, 'submit', '', null);
            return $record['id'];
        });
    }

    public function actions(array $duty, int $actor, bool $team): array
    {
        $employee = (int) $duty['employee_user_id'] === $actor;
        $reviewer = $team && ! $employee && $actor !== (int) $duty['created_by'];
        $actions = [];
        foreach (self::ACTIONS as $action => [$from, , $label]) {
            $review = in_array($action, ['approve', 'decline'], true);
            if ($duty['status'] === $from && ($review ? $reviewer : $employee && ! $team)) {
                $actions[$action] = $label;
            }
        }
        if (($employee || $team) && in_array($duty['status'], ['pending', 'approved', 'started', 'arrived'], true)) {
            $actions['cancel'] = 'Cancel duty';
        }
        return $actions;
    }

    public function transition(array $scope, ?array $branches, int $actor, ?int $owner, int $id, array $form): void
    {
        $revision = WorkInput::id($form['revision'] ?? null, 'Reload this duty before continuing.');
        $action = WorkInput::text($form['action'] ?? null, 1, 20, 'Select a duty action.');
        $min = in_array($action, ['decline', 'cancel'], true) ? 3 : 0;
        $reason = WorkInput::text($form['reason'] ?? '', $min, 120, 'Enter a reason of up to 120 characters for cancellation or decline.');
        $original = $this->duties->record($scope, $id, $branches, $owner)
            ?? throw new DomainException('The duty is outside your work scope.');
        $employeeId = (int) $original['employee_id'];
        $this->admin->write(function () use ($scope, $branches, $actor, $owner, $id, $revision, $action, $reason, $form, $employeeId): void {
            $employee = $this->activeEmployee($scope, $employeeId);
            $duty = $this->duties->record($scope, $id, $branches, $owner);
            if ($duty === null || ($owner !== null && (int) $employee['user_id'] !== $actor)) {
                throw new DomainException('The duty is outside your work scope.');
            }
            if ((int) $duty['revision'] !== $revision || ! isset($this->actions($duty, $actor, $owner === null)[$action])) {
                throw new DomainException('This action is unavailable or the duty has changed. Check its current status.');
            }
            $branch = $duty['work_branch_id'] === null ? null : (int) $duty['work_branch_id'];
            $changes = [];
            if ($action === 'approve' && $branch === null && ($form['work_branch_id'] ?? '') !== '') {
                $branch = WorkInput::id($form['work_branch_id'], 'Select a valid work branch.');
                $changes['work_branch_id'] = $branch;
            }
            if (in_array($action, ['approve', 'start'], true)) {
                $today = (new DateTimeImmutable('now', new DateTimeZone($duty['timezone'])))->format('Y-m-d');
                if ((int) $employee['branch_id'] !== (int) $duty['home_branch_id'] || $today > $duty['ends_on']
                    || ($action === 'start' && $today < $duty['starts_on'])) {
                    throw new DomainException('Use the current home branch and the scheduled duty dates.');
                }
                $this->requireBranch($scope, $branches, $branch);
            }
            if ($action === 'approve' && $this->duties->overlaps($employee, $duty['starts_on'], $duty['ends_on'], $id)) {
                throw new DomainException('An approved duty already overlaps these dates.');
            }
            $status = $action === 'cancel' ? 'cancelled' : self::ACTIONS[$action][1];
            $next = ['revision' => $revision + 1, 'status' => $status] + $changes;
            if (! $this->duties->change($scope, $id, $revision, $next)) {
                throw new DomainException('The duty changed. Reload it before continuing.');
            }
            $this->append($next + $duty, $actor, $action, $reason, array_intersect_key($duty, array_flip(['status', 'work_branch_id'])));
        });
    }

    private function activeEmployee(array $scope, int $id): array
    {
        $this->employees->lockForChange($scope, $id);
        $employee = $this->employees->requireInOrganization($scope, $id, true);
        $active = $this->employees->activeForAccount((int) $employee['user_id']);
        if ($active === null || (int) $active['id'] !== $id) {
            throw new DomainException('Select an active employee.');
        }
        return $active;
    }

    private function requireBranch(array $scope, ?array $branches, ?int $id): void
    {
        if ($id !== null && ! in_array($id, array_map('intval', array_column($this->duties->branches($scope, $branches), 'id')), true)) {
            throw new DomainException('Select an active work branch in your duty scope.');
        }
    }

    private function fields(array $form): array
    {
        $kind = WorkInput::text($form['kind'] ?? null, 1, 20, 'Select a duty type.');
        $start = $form['starts_on'] ?? null;
        $end = $form['ends_on'] ?? null;
        if (! isset(self::KINDS[$kind]) || ! is_string($start) || ! is_string($end) || ! AttendanceDates::validDate($start)
            || ! AttendanceDates::validDate($end) || $start < '1000-01-01' || $end < $start) {
            throw new DomainException('Select a duty type and a valid date range.');
        }
        $branch = $form['work_branch_id'] ?? '';
        $branch = $branch === '' ? null : WorkInput::id($branch, 'Select an available work branch.');
        $ref = WorkInput::text($form['case_reference'] ?? '', 0, 40, 'Enter a reference up to 40 characters.');
        if ($ref !== '' && preg_match('~\A[A-Za-z0-9][A-Za-z0-9._/-]*\z~', $ref) !== 1) {
            throw new DomainException('Use an internal reference with letters, numbers, dots, slashes, underscores or hyphens.');
        }
        return [
            'title' => WorkInput::text($form['title'] ?? null, 3, 120, 'Enter a duty title of 3 to 120 characters.'),
            'destination' => WorkInput::text($form['destination'] ?? '', $branch === null ? 3 : 0, 120, 'Enter the destination if there is no saved work branch.'),
            'cost_center' => WorkInput::text($form['cost_center'] ?? '', 0, 40, 'Enter a cost centre up to 40 characters.'),
            'case_reference' => $ref, 'kind' => $kind, 'starts_on' => $start, 'ends_on' => $end, 'work_branch_id' => $branch,
        ];
    }

    private function append(array $record, int $actor, string $action, string $reason, ?array $before): void
    {
        $scope = array_intersect_key($record, array_flip(['tenant_id', 'company_id']));
        $data = array_intersect_key($record, array_flip(['status', 'revision']));
        $this->events->append($scope + $data + [
            'duty_id' => $record['id'], 'actor_id' => $actor, 'action' => $action,
            'reason' => $reason, 'recorded_at' => Administration::now(),
        ]);
        $this->admin->record($actor, 'field_duty.' . $action, (int) $record['id'], $scope + ['branch_id' => $record['home_branch_id']],
            $before, $data + ['work_branch_id' => $record['work_branch_id']]);
    }
}
