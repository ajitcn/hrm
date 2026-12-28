<?php

namespace App\Modules\Communications\Services;

use App\Modules\Attendance\Models\EmergencyCheckoutModel;
use App\Modules\Employees\Services\EmployeeDocuments;
use App\Modules\Training\Models\TrainingAssignmentModel;
use App\Modules\Work\Models\WorkTaskModel;
use App\Modules\Work\Services\WorkPresenter;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class EmployeeReminders
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function forEmployee(array $employee, DateTimeImmutable $now): array
    {
        $today = $now->setTimezone(new DateTimeZone($employee['timezone']));
        $expiresBy = $today->modify('+30 days')->format('Y-m-d');
        $training = array_filter((new TrainingAssignmentModel($this->db))->forEmployee($employee), static fn (array $course): bool =>
            ($course['status'] === 'assigned' && $course['due_on'] !== null && $course['due_on'] <= $today->format('Y-m-d'))
            || ($course['status'] === 'completed' && $course['certificate_expires_on'] !== null && $course['certificate_expires_on'] <= $expiresBy));
        $taskFilters = (new WorkPresenter())->filters('', 'Overdue');
        $tasks = (new WorkTaskModel($this->db))->queue($employee, null, (int) $employee['id'], $taskFilters, 1, $now);
        $documents = array_filter((new EmployeeDocuments($this->db))->forSelfService($employee), static fn (array $document): bool => $document['due']);
        $groups = [
            [lang('Notifications.emergency'), 'my-attendance', count((new EmergencyCheckoutModel($this->db))->pending($employee))],
            [lang('Notifications.tasks'), 'my-tasks?status=Overdue', $tasks['total']],
            [lang('Notifications.training'), 'my-training', count($training)],
            [lang('Notifications.documents'), 'my-profile#my-documents', count($documents)],
        ];
        $reminders = [];
        foreach ($groups as [$label, $path, $count]) {
            if ($count > 0) {
                $reminders[] = ['label' => $label, 'url' => site_url($path), 'count' => $count];
            }
        }
        return $reminders;
    }
}
