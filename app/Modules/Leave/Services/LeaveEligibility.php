<?php

namespace App\Modules\Leave\Services;

use App\Modules\Employees\Services\ProbationReview;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Organizations\Services\PolicyDefaults;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class LeaveEligibility
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function types(array $employee, string $date): array
    {
        $rules = $this->rules($employee, $date);
        $types = (new LeaveTypeModel($this->db))->listForOrganization($employee, true);
        $probationTypes = $this->probationTypes($employee, $rules, $date);
        return array_values(array_filter($types, fn (array $type): bool => $this->allows($rules, (int) $type['id'])
            && ($probationTypes === null || in_array((int) $type['id'], $probationTypes, true))));
    }

    public function requireAllowed(array $employee, int $type, int $units, DateTimeImmutable $now): void
    {
        // Applying the rule on submission preserves the original terms of pending and approved requests.
        $date = $now->setTimezone(new DateTimeZone($employee['timezone']))->format('Y-m-d');
        $rules = $this->rules($employee, $date);
        if (! $this->allows($rules, $type)) {
            throw new DomainException('This leave type is currently unavailable for your branch.');
        }
        $probationTypes = $this->probationTypes($employee, $rules, $date);
        if ($probationTypes !== null && ! in_array($type, $probationTypes, true)) {
            throw new DomainException('This leave type is unavailable during probation.');
        }
        $max = $rules['max_leave_days'] ?? 0;
        if ($max > 0 && $units > $max * 2) {
            throw new DomainException("Your branch allows up to $max chargeable days per request.");
        }
    }

    private function rules(array $employee, string $date): array
    {
        return (new PolicyDefaults($this->db))->onDate($employee, (int) $employee['branch_id'], 'leave', $date);
    }

    private function probationTypes(array $employee, array $rules, string $date): ?array
    {
        $probation = $rules['probation_leave'] ?? [];
        if (($probation['mode'] ?? '') !== 'selected' || ! (new ProbationReview($this->db))->underProbationOn($employee, $date)) {
            return null;
        }
        return $probation['type_ids'] ?? [];
    }

    private function allows(array $rules, int $type): bool
    {
        return match ($rules['leave_mode'] ?? 'all') {
            'all' => true,
            'selected' => in_array($type, $rules['leave_type_ids'] ?? [], true),
            default => false,
        };
    }
}
