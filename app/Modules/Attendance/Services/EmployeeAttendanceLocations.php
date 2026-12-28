<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\EmployeeAttendanceLocationModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Organizations\Services\BranchLocationDetails;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DomainException;
use JsonException;

final class EmployeeAttendanceLocations
{
    private const PIN_FIELDS = ['latitude' => true, 'longitude' => true];
    public const ADDRESS_LIMIT = BranchLocationDetails::ADDRESS_LIMIT;

    public function __construct(private BaseConnection $db)
    {
    }

    public function save(
        array $scope,
        ?array $branches,
        int $employeeId,
        int $actor,
        string $key,
        int $revision,
        bool $enabled,
        array $input,
    ): void {
        $label = $input['label'];
        $reason = $input['reason'];
        if ($label === '' || mb_strlen($label) > 80 || $reason === '' || mb_strlen($reason) > 200
            || ! preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            throw new DomainException('Enter a location name and a reason, and reopen the editor if the record has changed.');
        }
        $area = AttendanceGeofence::area($input);
        $address = $this->normalizeAddress($input);
        $dates = AttendanceLocationPeriod::dates($input['starts_on'] ?? '', $input['ends_on'] ?? '');
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $branches, $employeeId, $actor, $key, $revision, $enabled, $label, $reason, $area, $dates, $address): void {
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, $employeeId);
            $employee = $this->authorizedEmployee($scope, $branches, $employeeId, $actor);
            $this->writeRule($employee, $actor, $key, $revision, $enabled, $label, $area, $dates, $reason, $address);
        });
    }

    /** The request review transaction holds the employee lock. */
    public function activateApproved(
        array $employee,
        int $actor,
        array $request,
        array $input,
        DateTimeImmutable $at,
    ): int {
        $area = AttendanceGeofence::area($input);
        $dates = AttendanceLocationPeriod::dates($input['starts_on'], $input['ends_on']);
        $window = AttendanceLocationPeriod::window($dates, $employee['timezone']);
        if ($window['expires_at'] !== null && $window['expires_at'] <= AttendanceLocationPeriod::utc($at)) {
            throw new DomainException('Enter a new end date before approving this expired period.');
        }

        return $this->writeRule($employee, $actor, bin2hex(random_bytes(16)), 0, true, $request['label'], $area, $dates,
            'Approved employee location request #' . $request['id'], $this->normalizeAddress($input));
    }

    private function writeRule(
        array $employee,
        int $actor,
        string $key,
        int $revision,
        bool $enabled,
        string $label,
        array $area,
        array $dates,
        string $reason,
        ?string $address,
    ): int {
        $model = new EmployeeAttendanceLocationModel($this->db);
        $before = $model->findCurrent($employee, $key);
        $timezone = $before['period_timezone'] ?? $employee['timezone'];
        $window = AttendanceLocationPeriod::window($dates, $timezone);
        $centre = array_intersect_key($area, self::PIN_FIELDS);
        $previous = $before === null ? [] : self::locationDetails($before);
        // Older clients without an address field may update an unchanged pin without clearing its address.
        if ($address === null && $centre === array_intersect_key($previous, self::PIN_FIELDS)) {
            $address = $previous['address'] ?? null;
        }
        $privateLocation = $address === null || $address === '' ? $centre : $centre + ['address' => $address];
        $values = ['label' => $label, 'enabled' => (int) $enabled, 'radius_m' => $area['radius_m']] + $window;
        if ($before !== null && array_intersect_key($before, $values) == $values && $previous === $privateLocation) {
            return (int) $before['id'];
        }
        if ((int) ($before['revision'] ?? 0) !== $revision) {
            throw new DomainException('The employee location changed. Reload the page before saving.');
        }

        $id = (int) $model->insert([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
            'employee_id' => $employee['id'], 'location_key' => $key, 'revision' => $revision + 1,
            'centre_ciphertext' => (new EmployeeRecordEncryption())->seal(json_encode($privateLocation, JSON_THROW_ON_ERROR)),
        ] + $values);
        $audit = ['enabled' => true, 'radius_m' => true, 'starts_at' => true, 'expires_at' => true, 'period_timezone' => true];
        (new Administration($this->db))->record($actor, 'employee_attendance_location.configured', $id, $employee,
            $before === null ? null : array_intersect_key($before, $audit),
            array_intersect_key($values, $audit) + ['employee_id' => $employee['id'], 'reason' => $reason]);
        return $id;
    }

    public function authorizedEmployee(array $scope, ?array $branches, int $id, int $actor): array
    {
        $employee = (new EmployeeModel($this->db))->requireInOrganization($scope, $id, true);
        $branch = (int) $employee['branch_id'];
        $homeBranch = (new OrganizationReadModel($this->db))->activeBranch($scope, $branch);
        if ((int) $employee['user_id'] === $actor || ($branches !== null && ! in_array($branch, $branches, true))
            || $homeBranch === null) {
            throw new DomainException('Select an active employee in a branch you are authorized to manage. Another administrator must manage your own locations.');
        }
        return $employee + ['timezone' => $homeBranch['timezone'], 'home_branch_name' => $homeBranch['name']];
    }

    public static function centre(array $row): array
    {
        return array_intersect_key(self::locationDetails($row), self::PIN_FIELDS);
    }

    public static function locationDetails(array $row): array
    {
        try {
            $centre = json_decode((new EmployeeRecordEncryption())->open($row['centre_ciphertext']), true, flags: JSON_THROW_ON_ERROR);
        } catch (DomainException | JsonException) {
            throw new DomainException('This employee location is temporarily unavailable. Contact an administrator.');
        }
        if (! is_array($centre) || ! isset($centre['latitude'], $centre['longitude'])) {
            throw new DomainException('This employee location is temporarily unavailable. Contact an administrator.');
        }
        return $centre;
    }

    private function normalizeAddress(array $input): ?string
    {
        if (! array_key_exists('address', $input)) {
            return null;
        }
        $address = $input['address'];
        if (! is_string($address) || mb_strlen(trim($address)) > self::ADDRESS_LIMIT
            || preg_match('/[\x00-\x1F\x7F]/', $address) === 1) {
            throw new DomainException('Enter an address of up to ' . self::ADDRESS_LIMIT . ' characters on one line.');
        }

        return trim($address);
    }
}
