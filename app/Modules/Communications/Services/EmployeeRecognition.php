<?php

namespace App\Modules\Communications\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Communications\Models\EmployeeRecognitionModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeRecognition
{
    private const LABELS = [
        'help' => 'Thank you for your help', 'teamwork' => 'Thank you for your teamwork',
        'birthday' => 'Happy birthday', 'anniversary' => 'Happy work anniversary',
    ];

    public function __construct(private BaseConnection $db)
    {
    }

    public function ownMilestones(array $employee, DateTimeImmutable $now): array
    {
        return $this->milestones($employee + ['birthday' => true, 'anniversary' => true], $now->setTimezone(new DateTimeZone($employee['timezone'])));
    }

    public function directory(array $employee, DateTimeImmutable $now): array
    {
        $model = new EmployeeRecognitionModel($this->db);
        $today = $now->setTimezone(new DateTimeZone($employee['timezone']));
        $peers = [];
        $milestones = [];
        foreach ($model->colleagues($employee) as $colleague) {
            $peers[(int) $colleague['id']] = $colleague['name'];
            foreach ($this->milestones($colleague, $today) as $kind => $label) {
                $milestones[] = ['id' => (int) $colleague['id'], 'name' => $colleague['name'], 'kind' => $kind, 'label' => $label];
            }
        }
        $received = array_map(static fn (array $row): array => [
            'label' => self::LABELS[$row['kind']], 'name' => $row['name'], 'date' => $row['posted_on'],
        ], $model->received($employee));
        return compact('peers', 'milestones', 'received') + [
            'personal' => $this->ownMilestones($employee, $now), 'preferences' => $model->preferences($employee),
        ];
    }

    public function preferences(array $employee, int $actor, array $input): void
    {
        $settings = ['birthday' => (int) (($input['birthday'] ?? null) === '1'),
            'anniversary' => (int) (($input['anniversary'] ?? null) === '1')];
        $admin = new Administration($this->db);
        $admin->write(function () use ($employee, $actor, $settings, $admin): void {
            $current = $this->lockEmployee($employee, $actor);
            $model = new EmployeeRecognitionModel($this->db);
            $before = array_intersect_key($model->preferences($current), $settings);
            $model->setPreferences($current, $settings);
            $admin->record($actor, 'milestones.preferences', (int) $current['id'], $current, $before, $settings);
        });
    }

    public function send(array $employee, int $actor, int $recipient, string $kind, DateTimeImmutable $now): void
    {
        if (! isset(self::LABELS[$kind]) || $recipient < 1 || $recipient === (int) $employee['id']) {
            throw new DomainException('Choose a colleague and an available message.');
        }
        (new Administration($this->db))->write(function () use ($employee, $actor, $recipient, $kind, $now): void {
            $employees = new EmployeeModel($this->db);
            $ids = [(int) $employee['id'], $recipient];
            sort($ids, SORT_NUMERIC);
            // Match preference and branch writers' employee locks before accepting a wish.
            foreach ($ids as $id) {
                $employees->lockForChange($employee, $id);
            }
            $current = $employees->activeForAccount($actor);
            if ($current === null || (int) $current['id'] !== (int) $employee['id']) {
                throw new DomainException('Employee access denied.');
            }
            $model = new EmployeeRecognitionModel($this->db);
            $target = $model->colleagues($current, $recipient)[0] ?? null;
            $today = $now->setTimezone(new DateTimeZone($current['timezone']));
            if ($target === null || (in_array($kind, ['birthday', 'anniversary'], true) && ! isset($this->milestones($target, $today)[$kind]))) {
                throw new DomainException('That colleague or milestone is unavailable.');
            }
            $model->send($current, $recipient, $kind, $today->format('Y-m-d'), Administration::now());
        });
    }

    private function lockEmployee(array $employee, int $actor): array
    {
        $employees = new EmployeeModel($this->db);
        $employees->lockForChange($employee, (int) $employee['id']);
        $current = $employees->activeForAccount($actor);
        if ($current === null || (int) $current['id'] !== (int) $employee['id']) {
            throw new DomainException('Employee access denied.');
        }
        return $current;
    }

    private function milestones(array $employee, DateTimeImmutable $today): array
    {
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        $results = [];
        foreach (['birthday' => 'birth_date', 'anniversary' => 'start_date'] as $kind => $field) {
            $value = $profile[$field] ?? '';
            if (empty($employee[$kind]) || ! is_string($value) || ! AttendanceDates::validDate($value)) {
                continue;
            }
            $recorded = new DateTimeImmutable($value, $today->getTimezone());
            $elapsed = (int) $today->format('Y') - (int) $recorded->format('Y');
            $monthDay = $recorded->format('m-d');
            if ($monthDay === '02-29' && $today->format('L') === '0') {
                $monthDay = '02-28';
            }
            if ($elapsed > 0 && $monthDay === $today->format('m-d')) {
                $results[$kind] = $kind === 'birthday' ? self::LABELS[$kind] : $elapsed . ($elapsed === 1 ? ' year of service' : ' years of service');
            }
        }
        return $results;
    }
}
