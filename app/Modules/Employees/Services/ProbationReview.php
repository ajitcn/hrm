<?php

namespace App\Modules\Employees\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class ProbationReview
{
    public const FILTER_LABELS = [
        'under' => 'Under probation',
        'scheduled' => 'Probation scheduled',
        'due' => 'Probation review due',
        'extended' => 'Probation extended',
        'confirmed' => 'Probation confirmed',
        'none' => 'No probation',
    ];

    public function __construct(private BaseConnection $db)
    {
    }

    public static function state(array $profile, ?array $review, DateTimeImmutable $today): array
    {
        $start = $profile['start_date'] ?? '';
        $deadline = $profile['probation_review_date'] ?? '';
        if (! AttendanceDates::validDate($start) || ! AttendanceDates::validDate($deadline) || $deadline <= $start) {
            return ['status' => 'none', 'label' => '', 'start' => '', 'deadline' => '', 'confirmedOn' => '', 'reviewId' => 0];
        }

        $kind = $review['kind'] ?? '';
        if ($kind === 'probation_extended') {
            $details = json_decode($review['details'], true, flags: JSON_THROW_ON_ERROR);
            $deadline = $details['next_review_date'];
        }
        $confirmedOn = $kind === 'probation_confirmed' ? $review['effective_date'] : '';
        $date = $today->format('Y-m-d');
        $status = match (true) {
            $confirmedOn !== '' => 'confirmed',
            $date < $start => 'scheduled',
            $date >= $deadline => 'due',
            $kind === 'probation_extended' => 'extended',
            default => 'under',
        };
        $label = self::FILTER_LABELS[$status];

        return compact('status', 'label', 'start', 'deadline', 'confirmedOn') + ['reviewId' => (int) ($review['id'] ?? 0)];
    }

    public static function version(array $employee, array $state): string
    {
        return hash('sha256', implode('|', [$employee['branch_id'], $state['start'], $state['deadline'], $state['reviewId']]));
    }

    public function underProbationOn(array $employee, string $date): bool
    {
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        $state = self::state(
            $profile,
            (new EmployeeHistoryModel($this->db))->latestProbationReview($employee, $date),
            new DateTimeImmutable($date, new DateTimeZone($employee['timezone'])),
        );
        // A due or extended review leaves probation in effect until a confirmation is recorded.
        return $state['start'] !== '' && $state['start'] <= $date && $state['confirmedOn'] === '';
    }

    public function decide(array $scope, int $id, int $actor, string $action, string $reason, string $nextDate, string $version): void
    {
        if (! in_array($action, ['confirm', 'extend'], true) || $reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Choose a probation decision and enter a reason up to 200 characters.');
        }

        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $id, $actor, $action, $reason, $nextDate, $version, $admin): void {
            $employees = new EmployeeModel($this->db);
            // Lock the employee before reading either the onboarding terms or the latest review.
            $employees->lockForChange($scope, $id);
            $employee = $employees->requireInOrganization($scope, $id, true);
            if ((int) $employee['user_id'] === $actor) {
                throw new DomainException('Ask another administrator to review your probation.');
            }
            $branch = (new OrganizationReadModel($this->db))->activeBranch($scope, (int) $employee['branch_id']);
            if ($branch === null) {
                throw new DomainException('Assign an active branch before reviewing probation.');
            }
            $today = new DateTimeImmutable('today', new DateTimeZone($branch['timezone']));
            $date = $today->format('Y-m-d');
            $history = new EmployeeHistoryModel($this->db);
            $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
            $state = self::state($profile, $history->latestProbationReview($employee), $today);
            if (! hash_equals(self::version($employee, $state), $version)) {
                throw new DomainException('Probation details have changed. Reload the page before making a decision.');
            }
            if ($state['start'] === '' || $state['start'] > $date || $state['confirmedOn'] !== '') {
                throw new DomainException('Only started, unconfirmed probation can be reviewed.');
            }
            if ($action === 'extend' && (! AttendanceDates::validDate($nextDate) || $nextDate <= max($state['deadline'], $date))) {
                throw new DomainException('Choose a new review date after both today and the current review date.');
            }

            $event = $action === 'confirm' ? 'probation_confirmed' : 'probation_extended';
            $details = ['previous_review_date' => $state['deadline']];
            if ($action === 'extend') {
                $details['next_review_date'] = $nextDate;
            }
            $history->append($employee, $actor, $event, $date, $details + ['reason' => $reason]);
            $admin->record($actor, 'employee.' . $event, $id, $scope + ['branch_id' => $employee['branch_id']],
                ['review_date' => $state['deadline']], $details + ['effective_date' => $date, 'reason' => $reason]);
        });
    }
}
