<?php

namespace App\Modules\Attendance\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\AttendanceLocationRequestModel;
use App\Modules\Attendance\Models\EmployeeAttendanceLocationModel;
use App\Modules\Attendance\Services\AttendanceLocationDirectory;
use App\Modules\Attendance\Services\AttendanceLocationPeriod;
use App\Modules\Attendance\Services\AttendancePlaceSearch;
use App\Modules\Attendance\Services\EmployeeAttendanceLocations;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeSectionPresenter;
use App\Modules\Organizations\Controllers\OrganizationController;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\AttendanceMaps;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeAttendanceLocationsController extends OrganizationController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $branchIds] = $this->authorize($companyId, 'attendance_location');
        } catch (DomainException) {
            return $this->denied();
        }

        $path = $this->path($companyId);
        $search = RecordQuery::search($this->request->getGet('q'));
        $activeFilterCount = $search === '' ? 0 : 1;
        $actor = (int) auth()->id();
        $rows = (new EmployeeModel())->forAttendanceLocationSetup($scope, $branchIds, $actor, $search);
        $pending = (new AttendanceLocationRequestModel())->pending($scope, $branchIds, $actor);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $expiring = array_map(static fn (array $row): array => $row + AttendanceLocationPeriod::display($row),
            (new EmployeeAttendanceLocationModel())->expiring(
                $scope, $branchIds, $actor, AttendanceLocationPeriod::utc($now), AttendanceLocationPeriod::utc($now->modify('+14 days')),
            ));
        $directory = new AttendanceLocationDirectory();
        return $this->page(compact('org', 'permissions', 'path') + [
            'section' => 'attendance', 'navigationKey' => 'employee-attendance-locations',
            'featureView' => 'App\Modules\Attendance\Views\employee_location_list',
            'pageDescription' => 'Manage individual attendance locations and review submitted work locations.',
            'primaryRecordAction' => ['label' => 'Branch locations', 'href' => site_url("organization/$companyId/attendance/location"), 'quiet' => true, 'icon' => 'building'],
            'locationSections' => [
                ['label' => 'Employee locations', 'url' => '#location-employees', 'count' => count($rows), 'tone' => 'info', 'active' => false],
                ['label' => 'Pending requests', 'url' => '#location-pending', 'count' => count($pending), 'tone' => 'warning', 'active' => false],
                ['label' => 'Expiring soon', 'url' => '#location-expiring', 'count' => count($expiring), 'tone' => 'warning', 'active' => false],
            ],
            'employees' => $directory->employees($rows, $path),
            'pending' => $directory->requests($pending, $path, new DateTimeZone($org['timezone'])),
            'expiring' => $directory->expiring($expiring, $path),
            'searchForm' => ['path' => $path, 'q' => $search, 'label' => 'Employee or home branch', 'resetUrl' => site_url($path), 'activeCount' => $activeFilterCount],
        ]);
    }

    public function employee(int $companyId, int $id)
    {
        try {
            [$org, $scope, $permissions, $branchIds] = $this->authorize($companyId, 'attendance_location');
            $employee = (new EmployeeAttendanceLocations(db_connect()))->authorizedEmployee($scope, $branchIds, $id, (int) auth()->id());
        } catch (DomainException) {
            return $this->denied();
        }

        $basePath = $this->path($companyId);
        $path = $basePath . '/' . $id;
        $map = config(AttendanceMaps::class);
        $mapSearch = (new AttendancePlaceSearch($map))->editorOptions(true);
        $searchUrl = site_url($path . '/search');
        $testUrl = site_url($path . '/test');
        $directory = new AttendanceLocationDirectory();
        $initialCentre = ['latitude' => '', 'longitude' => ''];
        $rows = [];
        $pending = [];
        $notice = null;
        $now = AttendanceLocationPeriod::utc(new DateTimeImmutable());
        $zone = new DateTimeZone($employee['timezone']);
        foreach ((new EmployeeAttendanceLocationModel())->current($employee) as $row) {
            try {
                $centre = EmployeeAttendanceLocations::locationDetails($row);
            } catch (DomainException $error) {
                $notice = $error->getMessage();
                continue;
            }
            $rows[] = $centre + [
                'key' => $row['location_key'], 'revision' => (int) $row['revision'],
                'label' => $row['label'], 'enabled' => (bool) $row['enabled'],
                'editor' => 'employee-location-' . $row['id'],
                'searchUrl' => $searchUrl, 'testUrl' => $testUrl,
                'locationStatus' => AttendanceLocationPeriod::status($row, $now),
                'timezone' => $row['period_timezone'] ?? $employee['timezone'],
            ] + $directory->radiusSettings((int) $row['radius_m']) + AttendanceLocationPeriod::display($row);
        }
        foreach ((new AttendanceLocationRequestModel())->pending($scope, $branchIds, (int) auth()->id(), $id) as $request) {
            try {
                $centre = EmployeeAttendanceLocations::centre($request);
            } catch (DomainException $error) {
                $notice = $error->getMessage();
                continue;
            }
            $editor = 'review-location-' . $request['id'];
            $pending[] = $centre + [
                'label' => $request['label'], 'starts_on' => $request['starts_on'], 'ends_on' => $request['ends_on'],
                'reference' => 'Request #' . $request['id'], 'submitted' => $directory->submitted($request['submitted_at'], $zone),
                'editor' => $editor,
                'pinSubtitle' => $directory->pinSubtitle($editor, 'Submitted pin'),
                'action' => $path . '/requests/' . $request['id'], 'searchUrl' => $searchUrl, 'testUrl' => $testUrl,
                'timezone' => $employee['timezone'],
            ] + $directory->radiusSettings();
        }
        $newLocation = [
            'key' => bin2hex(random_bytes(16)), 'revision' => 0, 'label' => '', 'enabled' => true,
            'latitude' => '', 'longitude' => '', 'editor' => 'employee-location-new',
            'mapProvider' => 'google', 'showSetupGuidance' => true,
            'searchUrl' => $searchUrl, 'testUrl' => $testUrl, 'starts_on' => null, 'ends_on' => null, 'timezone' => $employee['timezone'],
        ] + $directory->radiusSettings();
        $primaryRecordAction = [
            'label' => 'Add location', 'href' => '#' . $newLocation['editor'], 'icon' => 'plus', 'editor' => true,
        ];
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), AttendanceLocationDirectory::SAVED_STATUSES);
        $overview = $directory->employeeOverview($rows, $pending, $path, $filters);
        $summary = (new EmployeeSectionPresenter())->prepare(compact('employee', 'scope', 'permissions'),
            'attendance-locations', $overview['summary'], display: [
                'branch' => $employee['home_branch_name'],
                'timezone' => $employee['timezone'],
                'note' => 'Active employee locations require a location check at Tap In and Tap Out, even when the branch radius is off.',
                'links' => [
                    ['label' => 'Attendance locations', 'href' => site_url($path), 'icon' => 'building', 'current' => true],
                    ['label' => 'Employee locations', 'href' => site_url($basePath), 'icon' => 'list'],
                ],
            ]);
        return $this->page(compact('org', 'permissions', 'employee', 'path', 'initialCentre', 'map',
            'mapSearch', 'notice', 'newLocation', 'primaryRecordAction', 'pending') + $overview + $summary + [
            'section' => 'attendance', 'navigationKey' => 'employee-attendance-locations',
            'featureView' => 'App\Modules\Attendance\Views\employee_locations',
            'pageTitle' => 'Attendance locations',
            'pageDescription' => '',
        ]);
    }

    public function save(int $companyId, int $id)
    {
        try {
            [, $scope, , $branchIds] = $this->authorize($companyId, 'attendance_location');
            $service = new EmployeeAttendanceLocations(db_connect());
            $service->authorizedEmployee($scope, $branchIds, $id, (int) auth()->id());
        } catch (DomainException) {
            return $this->denied();
        }

        $redirect = redirect()->to(site_url($this->path($companyId) . '/' . $id));
        try {
            $revision = filter_var($this->request->getPost('revision'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $enabled = $this->input('enabled');
            if ($revision === false || ! in_array($enabled, ['0', '1'], true)) {
                throw new DomainException('Reload the location settings and choose whether to enable the location.');
            }
            $inputs = [];
            foreach (['label', 'reason', 'latitude', 'longitude', 'radius_km', 'starts_on', 'ends_on'] as $key) {
                $inputs[$key] = $this->input($key);
            }
            if ($this->request->getPost('address') !== null) {
                $inputs['address'] = $this->request->getPost('address');
            }
            $service->save($scope, $branchIds, $id, (int) auth()->id(), $this->input('location_key'), $revision, $enabled === '1', $inputs);
            return $redirect->with('admin_notice', 'Employee attendance location saved.');
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Employee attendance location save failed (database code {code}).', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'The location change could not be confirmed. Reload the page before retrying.');
        }
    }

    private function path(int $companyId): string
    {
        return "organization/$companyId/attendance/location/employees";
    }
}
