<?php

namespace App\Modules\Employees\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeOnboardingProfile
{
    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
    public const ASSIGNMENTS = [
        'shift' => 'Shift', 'weekly_off' => 'Weekly off',
        'attendance' => 'Attendance policy', 'leave' => 'Leave policy',
    ];
    public const EMERGENCY_FIELDS = [
        'emergency_name' => 'Emergency contact name',
        'emergency_relationship' => 'Emergency contact relationship',
        'emergency_phone' => 'Emergency contact phone',
    ];

    public static function masterDetails(string $kind, array $input): string
    {
        if ($kind === 'shift') {
            $start = $input['start_time'] ?? '';
            $end = $input['end_time'] ?? '';
            foreach ([$start, $end] as $time) {
                if (! is_string($time) || ! preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $time)) {
                    throw new DomainException('Enter valid shift start and end times.');
                }
            }
            $hours = $start . ' – ' . $end;
            AttendanceDates::requireSameDayShift($hours);
            return $hours;
        }
        if ($kind === 'weekly_off') {
            return WeeklyOffPattern::fromInput($input);
        }
        $rules = $input['rules'] ?? '';
        if (! is_string($rules) || mb_strlen($rules) > 1000) {
            throw new DomainException('Enter up to 1,000 characters for the policy description.');
        }
        return trim($rules);
    }

    public const FIELD_LIMITS = [
        'first_name' => 60, 'middle_name' => 60, 'last_name' => 60, 'gender' => 40, 'birth_date' => 10,
        'address_1' => 160, 'address_2' => 160, 'city' => 100, 'region' => 100, 'country' => 100,
        'postcode' => 24, 'phone' => 32, 'start_date' => 10, 'employment_type' => 40,
        'attendance_notes' => 600, 'leave_notes' => 600, 'tasks' => 1200,
        'emergency_name' => 120, 'emergency_relationship' => 60, 'emergency_phone' => 32, 'blood_group' => 3,
    ];

    public static function fromInput(array $input): array
    {
        $profile = [];
        foreach (self::FIELD_LIMITS as $field => $limit) {
            $value = $input[$field] ?? '';
            if (! is_string($value) || mb_strlen(trim($value)) > $limit) {
                throw new DomainException('Check the length of ' . str_replace('_', ' ', $field) . '.');
            }
            $profile[$field] = trim($value);
        }
        if ($profile['first_name'] === '' || $profile['last_name'] === '') {
            throw new DomainException('Enter the first and last name.');
        }
        if ($profile['blood_group'] !== '' && ! in_array($profile['blood_group'], self::BLOOD_GROUPS, true)) {
            throw new DomainException('Choose a valid blood group.');
        }
        foreach (['birth_date', 'start_date'] as $field) {
            if ($profile[$field] !== '' && (! preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $profile[$field], $parts)
                || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]))) {
                throw new DomainException('Enter valid dates in the onboarding form.');
            }
        }
        if ($profile['birth_date'] > (new DateTimeImmutable('today', new DateTimeZone('UTC')))->format('Y-m-d')) {
            throw new DomainException('Date of birth cannot be in the future.');
        }
        $completed = $input['completed_tasks'] ?? [];
        if (! is_array($completed) || array_filter($completed, 'is_string') !== $completed) {
            throw new DomainException('Check the onboarding tasks.');
        }
        $profile['completed_tasks'] = array_values(array_intersect(self::tasks($profile['tasks']), $completed));
        $unit = $input['probation_unit'] ?? '';
        $length = $input['probation_length'] ?? '';
        if ($unit !== '') {
            if (! in_array($unit, ['days', 'months'], true) || $profile['start_date'] === '') {
                throw new DomainException('Choose days or months and enter a start date for probation.');
            }
            $length = filter_var($length, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $unit === 'days' ? 730 : 24]]);
            if ($length === false) {
                throw new DomainException('Enter up to 730 days or 24 months for probation.');
            }
            $profile['probation_unit'] = $unit;
            $profile['probation_length'] = $length;
            $start = new DateTimeImmutable($profile['start_date']);
            $review = $start->modify("+$length $unit");
            if ($unit === 'months' && $start->format('j') !== $review->format('j')) {
                $review = $review->modify('last day of previous month');
            }
            $profile['probation_review_date'] = $review->format('Y-m-d');
        } elseif ($length !== '') {
            throw new DomainException('Choose a probation unit.');
        }
        return $profile;
    }

    public static function tasks(string $text): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []),
            static fn (string $task): bool => $task !== '')));
    }

}
