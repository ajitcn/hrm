<?php

namespace App\Modules\Attendance\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\AttendanceGeofenceModel;
use App\Modules\Attendance\Services\AttendanceGeofence;
use App\Modules\Attendance\Services\AttendanceLocationDirectory;
use App\Modules\Attendance\Services\AttendancePlaceSearch;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\BranchLocationDetails;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\AttendanceMaps;
use DomainException;

final class AttendanceLocationController extends OrganizationController
{
    private const STATUSES = ['Required', 'Off'];

    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $branchIds] = $this->authorize($companyId, 'attendance_location');
        } catch (DomainException) {
            return $this->denied();
        }

        $branches = array_filter((new OrganizationReadModel())->branches($scope), static fn (array $row): bool =>
            $row['archived_at'] === null && ($branchIds === null || in_array((int) $row['id'], $branchIds, true)));
        $policies = (new AttendanceGeofenceModel())->forBranches($scope, array_column($branches, 'id'));
        $path = $this->path($companyId);
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), self::STATUSES);
        $directory = new AttendanceLocationDirectory();
        $rows = [];
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($branches as $branch) {
            $id = (int) $branch['id'];
            $policy = $policies[$id] ?? [];
            $address = $branch['address'] ?? '';
            $status = empty($policy['enabled']) ? 'Off' : 'Required';
            if ($filters['q'] !== '' && mb_stripos($branch['name'] . ' ' . $address, $filters['q']) === false) {
                continue;
            }
            ++$counts[$status];
            if ($filters['status'] !== '' && $filters['status'] !== $status) {
                continue;
            }
            $editor = 'attendance-location-' . $id;
            $rows[] = [
                'id' => $id, 'name' => $branch['name'], 'enabled' => ! empty($policy['enabled']),
                'latitude' => $policy['latitude'] ?? '', 'longitude' => $policy['longitude'] ?? '',
                'revision' => (int) ($policy['revision'] ?? 0),
                'editor' => $editor,
                'pinSubtitle' => isset($policy['latitude'], $policy['longitude'])
                    ? $directory->pinSubtitle($editor, 'Saved pin', $address) : null,
                'branchAddress' => $address,
                'branchMapLink' => BranchLocationDetails::savedMapUrl($branch),
                'branchMapUrl' => BranchLocationDetails::mapUrl($branch),
                'searchUrl' => site_url($path . '/branches/' . $id . '/search'),
                'testUrl' => site_url($path . '/branches/' . $id . '/test'),
            ] + $directory->radiusSettings(isset($policy['radius_m']) ? (int) $policy['radius_m'] : null);
        }
        $map = config(AttendanceMaps::class);
        $mapSearch = (new AttendancePlaceSearch($map))->editorOptions(false);
        $initialCentre = ['latitude' => '', 'longitude' => ''];
        $locationLinks = [];
        foreach (['' => ['All branches', 'neutral'], 'Required' => ['Location required', 'success'], 'Off' => ['Location check off', 'neutral']] as $status => [$label, $tone]) {
            $query = http_build_query(array_filter(['q' => $filters['q'], 'status' => $status], static fn (string $value): bool => $value !== ''));
            $locationLinks[] = ['label' => $label, 'tone' => $tone, 'active' => $status === $filters['status'],
                'count' => $status === '' ? array_sum($counts) : $counts[$status],
                'url' => site_url($path) . ($query === '' ? '' : '?' . $query)];
        }

        return $this->page(compact('org', 'permissions', 'rows', 'path', 'map', 'initialCentre', 'mapSearch', 'filters', 'locationLinks') + [
            'section' => 'attendance',
            'navigationKey' => 'attendance-location',
            'featureView' => 'App\Modules\Attendance\Views\attendance_location',
            'pageDescription' => 'Set the branch locations and radii used for Tap In and Tap Out.',
            'primaryRecordAction' => ['label' => 'Employee locations', 'href' => site_url($path . '/employees'), 'icon' => 'people', 'quiet' => true],
            'collection' => $directory->branchRecords($rows, count($branches)),
            'searchForm' => $filters + [
                'path' => $path, 'resetUrl' => site_url($path), 'label' => 'Branch name or address',
                'statuses' => self::STATUSES, 'activeCount' => count(array_filter($filters, static fn ($value): bool => $value !== '')),
            ],
        ]);
    }

    public function save(int $companyId)
    {
        try {
            [, $scope, , $branchIds] = $this->authorize($companyId, 'attendance_location');
        } catch (DomainException) {
            return $this->denied();
        }

        $url = site_url($this->path($companyId));
        $filters = RecordQuery::filters($this->request->getPost('return_q'), $this->request->getPost('return_status'), self::STATUSES);
        $query = http_build_query(array_filter($filters, static fn ($value): bool => $value !== ''));
        $redirect = redirect()->to($query === '' ? $url : $url . '?' . $query);
        try {
            $revision = filter_var($this->request->getPost('revision'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $active = $this->input('enabled');
            if ($revision === false || ! in_array($active, ['0', '1'], true)) {
                throw new DomainException('Reload the location settings and choose whether to enable the radius.');
            }
            (new AttendanceGeofence(db_connect()))->configure(
                $scope, $branchIds, $this->number('branch_id') ?? 0, (int) auth()->id(), $revision, $active === '1',
                [
                    'latitude' => $this->input('latitude'),
                    'longitude' => $this->input('longitude'),
                    'radius_km' => $this->input('radius_km'),
                ],
                $this->input('reason'),
            );
            return $redirect->with('admin_notice', 'Attendance location saved.');
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Attendance location save failed (database code {code}).', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'The location change could not be confirmed. Reload the page before retrying.');
        }
    }

    private function path(int $companyId): string
    {
        return "organization/$companyId/attendance/location";
    }
}
