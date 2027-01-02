<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeNumberModel;
use App\Modules\Employees\Models\ProfileRequestModel;
use App\Modules\Employees\Services\EmployeeDocuments;
use App\Modules\Employees\Services\EmployeePhoto;
use App\Modules\Employees\Services\EmployeeSchedule;
use App\Modules\Employees\Services\ProfileChanges;
use App\Modules\Employees\Services\ProfileRequestPresenter;
use App\Modules\Employees\Services\SelfProfilePresenter;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class ProfileRequestsController extends EmployeeRecordController
{
    public function mine()
    {
        $db = db_connect();
        $employees = new EmployeeModel($db);
        $employee = $employees->activeForAccount((int) auth()->id());
        if ($employee === null) {
            return $this->denied();
        }
        helper('form');
        $requests = (new ProfileRequestModel())->forEmployee($employee);
        $hasPhoto = (new EmployeePhoto($db))->visible($employee, false);
        $photoUrl = $hasPhoto ? site_url('my-profile/photo') : base_url(EmployeePhoto::DEFAULT_IMAGE);
        $documents = (new EmployeeDocuments($db))->forSelfService($employee);
        $events = (new EmployeeHistoryModel($db))->forEmployee($employee);
        $today = new DateTimeImmutable('today', new DateTimeZone($employee['timezone']));
        $assignments = array_replace(
            $employees->dashboardAssignments($employee),
            (new EmployeeSchedule($db))->onDate($employee, $today->format('Y-m-d')) ?? [],
        );
        $number = $db->tableExists('hr_employee_numbers') ? (new EmployeeNumberModel($db))->assignedTo([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'], 'employee_id' => $employee['id'],
        ]) : null;
        $page = (new SelfProfilePresenter())->prepare(
            $employee, $photoUrl, $documents, $requests, $events, $assignments, $number['number'] ?? '', (string) auth()->user()?->email,
        );
        return $this->response->setHeader('Cache-Control', 'private, no-store')
            ->setBody(view('App\Modules\Employees\Views\my_profile', $page));
    }

    public function submit()
    {
        return $this->employeeChange(
            'my-profile',
            fn () => (new ProfileChanges(db_connect()))->request((int) auth()->id(), $this->request->getPost()),
            'Profile change sent for review.',
        );
    }

    public function index(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId);
        } catch (DomainException) {
            return $this->denied();
        }
        $employee = $data['employee'];
        $path = "organization/$companyId/employees/$employeeId";
        $branches = array_column((new OrganizationReadModel())->branches($data['scope']), null, 'id');
        $branch = $branches[$employee['branch_id']] ?? [];
        $zone = new DateTimeZone($branch['timezone'] ?? $data['org']['timezone']);
        $requests = (new ProfileRequestModel())->forEmployee($employee);
        $presented = (new ProfileRequestPresenter())->prepare(
            $requests, $employee, $zone, (int) $employee['user_id'] !== (int) auth()->id(), $this->request->getGet('status'),
        );
        $metrics = [];
        foreach ($presented['options'] as $key => $status) {
            $metrics[] = $status + ['count' => $presented['counts'][$key]];
        }
        $data += [
            'url' => "$path/profile-requests",
            'requests' => $presented,
        ];
        return $this->employeePage($data + $this->sectionSummary($data, 'profile-requests', $metrics, display: [
            'branch' => $branch['name'] ?? 'Unassigned',
        ]), 'profile_requests');
    }

    public function decide(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->employeeChange(
            "organization/$companyId/employees/$employeeId/profile-requests",
            fn () => (new ProfileChanges(db_connect()))->decide(
                $data['scope'], $employeeId, $this->number('request_id') ?? 0, (int) auth()->id(), $this->input('decision'), $this->input('reason'),
            ),
            'Profile request reviewed.',
        );
    }
}
