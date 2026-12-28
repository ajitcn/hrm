<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceGeofenceModel;
use App\Modules\Attendance\Models\EmployeeAttendanceLocationModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class AttendanceGeofence
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function configure(
        array $scope,
        ?array $branchIds,
        int $branchId,
        int $actor,
        int $revision,
        bool $enabled,
        array $location,
        string $reason,
    ): void {
        if (($branchIds !== null && ! in_array($branchId, $branchIds, true)) || $branchId < 1) {
            throw new DomainException('Choose a branch you are authorized to manage.');
        }
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter a reason of up to 200 characters.');
        }
        $values = ['enabled' => (int) $enabled];
        if ($enabled) {
            $values += self::area($location);
        } elseif (($location['latitude'] ?? '') !== '' || ($location['longitude'] ?? '') !== '') {
            // An inactive branch pin can be reused by employee locations without enforcing a radius.
            $values += self::centreInput($location);
        }

        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $branchId, $actor, $revision, $values, $reason): void {
            $model = new AttendanceGeofenceModel($this->db);
            $model->lockBranch($scope, $branchId, true);
            $before = $model->current($scope, $branchId);
            if ((int) ($before['revision'] ?? 0) !== $revision) {
                throw new DomainException('The branch radius changed. Reload the page before saving.');
            }
            $next = $values + ($before === null ? [] : array_intersect_key($before, array_flip(['latitude', 'longitude', 'radius_m'])));
            $auditFields = array_flip(['enabled', 'latitude', 'longitude', 'radius_m']);
            if ($before === null && ! $next['enabled'] && ! isset($next['latitude'])) {
                return;
            }
            if ($before !== null && array_intersect_key($before, $auditFields) == $next) {
                return;
            }
            $id = (int) $model->insert($scope + ['branch_id' => $branchId, 'revision' => $revision + 1] + $next);
            $admin->record($actor, 'attendance_location.configured', $id, $scope + ['branch_id' => $branchId],
                $before === null ? null : array_intersect_key($before, $auditFields), $next + ['reason' => $reason]);
        });
    }

    /** The tap transaction owns the employee lock. Keep only the policy and rounded evidence. */
    public function evidence(array $employee, int $branchId, array $location, string $direction, ?string $at = null): array
    {
        $model = new AttendanceGeofenceModel($this->db);
        $model->lockBranch($employee, $branchId, false);
        $policy = $model->current($employee, $branchId);
        $rules = empty($policy['enabled']) ? [] : [$policy + ['evidence' => 'geofence_id']];
        foreach ((new EmployeeAttendanceLocationModel($this->db))->current($employee, true, $at) as $personal) {
            $rules[] = $personal + ['evidence' => 'employee_location_id'];
        }
        if ($rules === []) {
            return [];
        }

        $sample = self::sample($location);
        if ($sample === null) {
            throw new DomainException('Allow location access and try again. Refresh My Attendance if your allowed locations have changed.');
        }
        $nearBoundary = false;
        foreach ($rules as $rule) {
            $centre = isset($rule['centre_ciphertext']) ? EmployeeAttendanceLocations::centre($rule) : $rule;
            $result = self::compare($centre + ['radius_m' => (int) $rule['radius_m']], $sample);
            if ($result['status'] === 'inside') {
                return [
                    $direction . '_' . $rule['evidence'] => (int) $rule['id'],
                    $direction . '_distance_m' => $result['distance_m'],
                    $direction . '_accuracy_m' => $result['accuracy_m'],
                ];
            }
            $nearBoundary = $nearBoundary || $result['status'] === 'boundary';
        }
        if ($nearBoundary) {
            throw new DomainException('Your location is too close to the boundary or too imprecise. Move farther inside an allowed area and try again.');
        }
        throw new DomainException('Your reported location is outside the permitted attendance locations.');
    }

    public static function area(array $input): array
    {
        $radius = $input['radius_km'] ?? null;
        $error = 'Please enter a radius from 0.001 to 20000 km with up to three decimal places, for example 2.5.';
        if (! is_string($radius) || ! preg_match('/\A([0-9]{1,5})?(?:[.,]([0-9]{1,3}))?\z/', trim($radius), $parts)) {
            throw new DomainException($error);
        }

        $metres = (int) ($parts[1] ?? '') * 1000 + (int) str_pad($parts[2] ?? '', 3, '0');
        if ($metres < 1 || $metres > 20000000) {
            throw new DomainException($error);
        }

        return self::centreInput($input) + ['radius_m' => $metres];
    }

    public static function centreInput(array $input): array
    {
        $latitude = self::decimal($input['latitude'] ?? null, -90, 90);
        $longitude = self::decimal($input['longitude'] ?? null, -180, 180);
        if ($latitude === null || $longitude === null) {
            throw new DomainException('Choose a valid pin on the map or enter its coordinates.');
        }

        return ['latitude' => number_format($latitude, 6, '.', ''), 'longitude' => number_format($longitude, 6, '.', '')];
    }

    public static function preview(array $area, array $reported): array
    {
        $rule = self::area($area);
        $sample = self::sample($reported);
        if ($sample === null) {
            throw new DomainException('Enter valid test coordinates and a positive accuracy in metres.');
        }

        return self::compare($rule, $sample);
    }

    private static function sample(array $location): ?array
    {
        $latitude = self::decimal($location['latitude'] ?? null, -90, 90);
        $longitude = self::decimal($location['longitude'] ?? null, -180, 180);
        $accuracy = self::decimal($location['accuracy_m'] ?? null, PHP_FLOAT_MIN, 40000000);

        return $latitude === null || $longitude === null || $accuracy === null ? null : [$latitude, $longitude, $accuracy];
    }

    private static function compare(array $rule, array $sample): array
    {
        [$latitude, $longitude, $accuracy] = $sample;
        $distance = self::distance($latitude, $longitude, (float) $rule['latitude'], (float) $rule['longitude']);
        $radius = (int) $rule['radius_m'];
        $status = $distance > $radius ? 'outside' : ($distance + $accuracy > $radius ? 'boundary' : 'inside');

        return ['status' => $status, 'distance_m' => (int) ceil($distance), 'accuracy_m' => (int) ceil($accuracy), 'radius_m' => $radius];
    }

    public static function radiusLabel(int $metres): string
    {
        return rtrim(rtrim(number_format($metres / 1000, 3, '.', ''), '0'), '.');
    }

    private static function decimal(mixed $value, float $minimum, float $maximum): ?float
    {
        if ((! is_string($value) && ! is_int($value) && ! is_float($value)) || ! is_numeric($value)) {
            return null;
        }
        $number = (float) $value;
        return is_finite($number) && $number >= $minimum && $number <= $maximum ? $number : null;
    }

    private static function distance(float $latitude, float $longitude, float $centreLat, float $centreLon): float
    {
        $a = sin(deg2rad($latitude - $centreLat) / 2) ** 2
            + cos(deg2rad($latitude)) * cos(deg2rad($centreLat)) * sin(deg2rad($longitude - $centreLon) / 2) ** 2;
        return 12742017.6 * asin(sqrt(max(0, min(1, $a))));
    }
}
