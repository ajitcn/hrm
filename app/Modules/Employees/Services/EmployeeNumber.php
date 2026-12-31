<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeNumberModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class EmployeeNumber
{
    public static function prefix(mixed $input): string
    {
        return self::normalize($input, 12, 'The prefix can contain up to 12 letters, digits, hyphens or underscores.');
    }

    public function __construct(private BaseConnection $db)
    {
    }

    public function checkImported(array $scope, string $number): void
    {
        if ($number === '') {
            return;
        }
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{0,39}$/D', $number)) {
            throw new DomainException('Employee Id must start with a letter or digit and use up to 40 letters, digits, spaces, hyphens or underscores.');
        }
        if ((new EmployeeNumberModel($this->db))->taken($scope, $number)) {
            throw new DomainException('This employee number is already in use in this organization.');
        }
    }

    /** Called inside the transaction holding the company and employee or onboarding row. */
    public function save(Administration $admin, int $actor, array $scope, int $id, bool $draft, mixed $input, bool $imported = false): void
    {
        $ownerKey = $draft ? 'onboarding_id' : 'employee_id';
        $owner = array_intersect_key($scope, array_flip(['tenant_id', 'company_id'])) + [$ownerKey => $id];
        $model = new EmployeeNumberModel($this->db);
        $previous = $model->assignedTo($owner);
        // An unchanged imported number may contain spaces or use a different prefix.
        if ($previous !== null && is_string($input) && trim($input) === $previous['number']) {
            return;
        }
        $number = $imported ? $input : self::normalize($input, 40, 'Use up to 40 letters, digits, hyphens or underscores for the employee number.');
        if ($previous !== null && ($number === '' || $number === $previous['number'])) {
            return;
        }
        if ($number === '') {
            $number = $model->nextAvailable($scope, $model->prefixForOrganization($scope));
        } elseif ($imported) {
            $this->checkImported($scope, $number);
        } else {
            $prefix = $model->prefixForOrganization($scope);
            if (! str_starts_with($number, $prefix)) {
                $number = $prefix . $number;
            }
            if (strlen($number) > 40) {
                throw new DomainException('The employee number including its prefix must be at most 40 characters.');
            }
            if ($number === ($previous['number'] ?? null)) {
                return;
            }
            if ($model->taken($scope, $number)) {
                throw new DomainException('This employee number is already in use in this organization.');
            }
        }
        if ($previous === null) {
            $model->insert($owner + ['number' => $number]);
        } else {
            $model->change($owner, $number);
        }
        $admin->record($actor, 'employee_number.changed', $id, $scope,
            [$ownerKey => $id, 'assigned' => $previous !== null],
            [$ownerKey => $id, 'assigned' => true]);
    }

    private static function normalize(mixed $input, int $limit, string $message): string
    {
        $value = is_string($input) ? strtoupper(trim($input)) : null;
        if ($value === null || strlen($value) > $limit
            || ($value !== '' && ! preg_match('/^[A-Z0-9][A-Z0-9_-]*$/D', $value))) {
            throw new DomainException($message);
        }
        return $value;
    }
}
