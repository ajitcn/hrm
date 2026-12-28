<?php

namespace App\Modules\Attendance\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\AttendanceLocationRequestModel;
use App\Modules\Attendance\Models\EmployeeAttendanceLocationModel;
use App\Modules\Attendance\Services\Attendance;
use App\Modules\Attendance\Services\AttendanceLocationPeriod;
use App\Modules\Attendance\Services\AttendanceLocationRequests;
use App\Modules\Attendance\Services\AttendancePlaceSearch;
use App\Modules\Attendance\Services\MyWorkLocationsPresenter;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Config\AttendanceMaps;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class MyWorkLocationsController extends BaseController
{
    private const PATH = 'my-attendance/locations';

    public function index()
    {
        $db = db_connect();
        $employee = (new Attendance($db))->employee((int) auth()->id());
        if ($employee === null) {
            return $this->response->setStatusCode(403)->setBody('Attendance access is unavailable.');
        }

        helper('form');
        $map = config(AttendanceMaps::class);
        $mapSearch = (new AttendancePlaceSearch($map))->editorOptions(true);
        unset($mapSearch['sources']['branches']);
        $requestId = RecordQuery::positiveId($this->request->getGet('request'));
        $focused = $requestId !== null;
        $presenter = new MyWorkLocationsPresenter();
        $data = $presenter->prepare(
            (new AttendanceLocationRequestModel($db))->own($employee, $requestId),
            (new EmployeeAttendanceLocationModel($db))->current($employee),
            AttendanceLocationPeriod::utc(new DateTimeImmutable()),
            new DateTimeZone($employee['timezone']),
            self::PATH,
        );
        $selectedRequest = $focused ? ($data['pending'][0] ?? $data['reviewed'][0] ?? null) : null;
        $linkedLocation = $selectedRequest['currentLocation']['locationKey'] ?? null;
        if ($linkedLocation !== null) {
            $data['locations'] = array_filter($data['locations'], static fn (array $location): bool => $location['locationKey'] !== $linkedLocation);
        }
        if (! $focused) {
            $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), MyWorkLocationsPresenter::FILTER_STATUSES);
            $data += $presenter->inventory($data['locations'], $data['pending'], $filters, self::PATH);
        }
        $row = [
            'editor' => 'submit-work-location',
            'label' => '',
            'latitude' => '',
            'longitude' => '',
            'starts_on' => null,
            'ends_on' => null,
            'timezone' => $employee['timezone'],
            'searchUrl' => site_url(self::PATH . '/search'),
        ];
        $initialCentre = ['latitude' => '', 'longitude' => ''];
        $backAction = ['label' => 'All work locations', 'href' => site_url(self::PATH), 'icon' => 'arrow', 'quiet' => true, 'compact' => true];

        return $this->response->setHeader('Cache-Control', 'private, no-store')->setBody(
            view('App\Modules\Attendance\Views\my_work_locations', $data + compact('map', 'mapSearch', 'row', 'initialCentre', 'focused', 'selectedRequest', 'backAction') + [
                'path' => self::PATH, 'requestKey' => bin2hex(random_bytes(16)),
            ]),
        );
    }

    public function submit()
    {
        $db = db_connect();
        $employee = (new Attendance($db))->employee((int) auth()->id());
        if ($employee === null) {
            return $this->response->setStatusCode(403)->setBody('Attendance access is unavailable.');
        }
        $redirect = redirect()->to(site_url(self::PATH));
        try {
            $input = [];
            foreach (['label', 'latitude', 'longitude', 'starts_on', 'ends_on'] as $key) {
                $input[$key] = $this->value($key);
            }
            (new AttendanceLocationRequests($db))->submit($employee, $this->value('request_key'), $input, new DateTimeImmutable());
            return $redirect->with('admin_notice', 'Work location sent to HR for approval.');
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Work location submission failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to save. Check your requests before retrying.');
        }
    }

    private function value(string $key): string
    {
        $value = $this->request->getPost($key);
        return is_string($value) ? trim($value) : '';
    }
}
