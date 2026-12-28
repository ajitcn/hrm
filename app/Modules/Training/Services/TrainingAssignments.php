<?php

namespace App\Modules\Training\Services;

use App\Libraries\PrivatePdf;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Training\Models\TrainingAssignmentModel;
use App\Modules\Training\Models\TrainingCourseModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class TrainingAssignments
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function assign(array $scope, int $employeeId, int $courseId, int $actor, string $due, string $key, string $reason, ?array $branches = null): void
    {
        if (! AttendanceDates::validDate($due) || ! preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            throw new DomainException('Enter a valid training due date. Reload the form if it is out of date.');
        }
        $this->requireReason($reason);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $employeeId, $courseId, $actor, $due, $key, $reason, $branches): void {
            $organization = new OrganizationReadModel($this->db);
            $organization->lock($scope);
            $employee = $this->lockEmployee($scope, $employeeId, $actor, $branches);
            $model = new TrainingAssignmentModel($this->db);
            $prior = $model->byRequest($employee, $key);
            if ($prior !== null) {
                if ((int) $prior['assigned_by'] === $actor && (int) $prior['course_id'] === $courseId && $prior['initial_due_on'] === $due) {
                    return;
                }
                throw new DomainException('Reload the form before creating a different assignment.');
            }
            if (! $employee['active']) {
                throw new DomainException('Assign training to active employees only.');
            }
            $branch = $organization->activeBranch($scope, (int) $employee['branch_id'])
                ?? throw new DomainException('Choose an employee assigned to an active branch.');
            $course = (new TrainingCourseModel($this->db))->findInOrganization($scope, $courseId);
            if ($course['archived_at'] !== null || $model->openForCourse($employee, $courseId)) {
                throw new DomainException('Choose an active course without an open assignment for this employee.');
            }
            $instant = Administration::now();
            $today = $this->localDate($instant, $branch['timezone']);
            if ($due < $today) {
                throw new DomainException('Choose today or a future due date in the employee’s branch.');
            }
            // Snapshot the course and branch calendar for this training cycle.
            $id = (int) $model->insert($scope + [
                'employee_id' => $employeeId, 'course_id' => $courseId, 'assignment_branch_id' => $branch['id'],
                'course_code' => $course['code'], 'course_name' => $course['name'], 'validity_months' => $course['validity_months'],
                'timezone' => $branch['timezone'], 'assigned_by' => $actor, 'assigned_at' => $instant,
                'assigned_on' => $today, 'due_on' => $due, 'initial_due_on' => $due, 'request_key' => $key,
            ]);
            $admin->record($actor, 'training.assigned', $id, $employee, null, [
                'employee_id' => $employeeId, 'course_id' => $courseId, 'due_on' => $due, 'reason' => $reason,
            ]);
        });
    }

    public function change(array $scope, int $employeeId, int $id, int $actor, int $revision, string $action, array $input, ?string $pdf, ?array $branches = null): void
    {
        $this->requireReason($input['reason']);
        $protected = $action === 'complete' && $pdf !== null ? (new PrivatePdf())->protect($pdf) : null;
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $employeeId, $id, $actor, $revision, $action, $input, $protected, $branches): void {
            $employee = $this->lockEmployee($scope, $employeeId, $actor, $branches);
            $model = new TrainingAssignmentModel($this->db);
            $row = $model->requireForEmployee($employee, $id);
            if ($revision !== (int) $row['revision'] || ! in_array($row['status'], ['assigned', 'in_progress'], true)) {
                throw new DomainException('This assignment changed or is already closed. Reload the page.');
            }
            $instant = Administration::now();
            $today = $this->localDate($instant, $row['timezone']);
            $changes = match ($action) {
                'update' => $this->update($row, $input, $today),
                'complete' => $this->completion($row, $input, $protected, $instant, $today, $actor),
                'cancel' => ['status' => 'cancelled', 'open_slot' => null, 'cancelled_at' => $instant, 'cancel_reason' => $input['reason']],
                default => throw new DomainException('Choose a valid assignment action.'),
            };
            $model->revise($employee, $row, $changes);
            // Evidence content, file metadata and completion notes stay in the training record.
            $audit = array_intersect_key($changes, array_flip(['status', 'due_on', 'completed_on', 'certificate_expires_on', 'has_evidence_pdf']));
            $admin->record($actor, 'training.' . $action, $id, $employee, array_intersect_key($row, $audit),
                $audit + ['employee_id' => $employeeId, 'reason' => $input['reason']]);
        });
    }

    private function lockEmployee(array $scope, int $id, int $actor, ?array $branches): array
    {
        $employees = new EmployeeModel($this->db);
        $employees->lockForChange($scope, $id);
        $employee = $employees->requireInOrganization($scope, $id, branches: $branches);
        if ((int) $employee['user_id'] === $actor) {
            throw new DomainException('Ask another training administrator to manage your training record.');
        }
        return $employee;
    }

    private function update(array $row, array $input, string $today): array
    {
        $due = $input['due_on'];
        if (! in_array($input['status'], ['assigned', 'in_progress'], true) || ! AttendanceDates::validDate($due)
            || ($due !== $row['due_on'] && $due < $today)) {
            throw new DomainException('Choose Assigned or In progress and save an unchanged or future due date.');
        }
        return ['status' => $input['status'], 'due_on' => $due];
    }

    private function completion(array $row, array $input, ?string $pdf, string $instant, string $today, int $actor): array
    {
        $date = $input['completed_on'];
        if (! AttendanceDates::validDate($date) || $date < $row['assigned_on'] || $date > $today) {
            throw new DomainException('Enter a completion date between the assignment date and today.');
        }
        $expires = $input['certificate_expires_on'];
        $months = (int) $row['validity_months'];
        if ($expires === '' && $months > 0) {
            $day = new DateTimeImmutable($date, new DateTimeZone($row['timezone']));
            $month = $day->modify('first day of this month')->modify("+$months months");
            $expires = $month->format('Y-m-') . str_pad((string) min((int) $day->format('j'), (int) $month->format('t')), 2, '0', STR_PAD_LEFT);
        }
        if ($expires !== '' && (! AttendanceDates::validDate($expires) || $expires < $date)) {
            throw new DomainException('Certificate expiry must be on or after the completion date.');
        }
        if (($expires !== '' && $pdf === null) || ($pdf === null && $input['evidence_note'] === '') || mb_strlen($input['evidence_note']) > 240) {
            throw new DomainException('Enter a completion evidence note or upload a PDF. An expiring certificate requires a PDF.');
        }
        return [
            'status' => 'completed', 'open_slot' => null, 'completed_on' => $date, 'completed_at' => $instant, 'completed_by' => $actor,
            'certificate_expires_on' => $expires === '' ? null : $expires, 'evidence_note' => $input['evidence_note'] ?: null,
            'has_evidence_pdf' => (int) ($pdf !== null), 'evidence_pdf' => $pdf,
        ];
    }

    private function localDate(string $instant, string $zone): string
    {
        return (new DateTimeImmutable($instant))->setTimezone(new DateTimeZone($zone))->format('Y-m-d');
    }

    private function requireReason(string $value): void
    {
        if ($value === '' || mb_strlen($value) > 200) {
            throw new DomainException('Enter a reason of up to 200 characters.');
        }
    }
}
