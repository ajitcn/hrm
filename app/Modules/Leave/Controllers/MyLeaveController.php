<?php

namespace App\Modules\Leave\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Models\LeaveHolidayModel;
use App\Modules\Leave\Models\LeaveLedgerModel;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Leave\Services\LeaveBalances;
use App\Modules\Leave\Services\LeaveEligibility;
use App\Modules\Leave\Services\LeavePresenter;
use App\Modules\Leave\Services\LeaveSchedule;
use App\Modules\Leave\Services\LeaveWorkflow;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class MyLeaveController extends BaseController
{
    public function index()
    {
        $db = db_connect();
        $employee = (new EmployeeModel($db))->activeForAccount((int) auth()->id());
        if ($employee === null) {
            return $this->response->setStatusCode(403)->setBody('Employee leave access is unavailable.');
        }
        helper('form');
        $today = (new DateTimeImmutable('now', new DateTimeZone($employee['timezone'])))->format('Y-m-d');
        $year = LeavePresenter::year($this->request->getGet('year'), (int) substr($today, 0, 4));
        $presenter = new LeavePresenter();
        $requestId = RecordQuery::positiveId($this->request->getGet('request'));
        return $this->response->setHeader('Cache-Control', 'private, no-store')->setBody(view('App\Modules\Leave\Views\my_leave', [
            'today' => $today, 'year' => $year, 'portions' => LeaveSchedule::PORTIONS, 'key' => bin2hex(random_bytes(16)),
            'activeFilterCount' => (int) ($year !== (int) substr($today, 0, 4)),
            'types' => (new LeaveEligibility($db))->types($employee, $today),
            'balanceRows' => (new LeaveBalances($db))->overview($employee, $year),
            'ledger' => array_map($presenter->ledger(...), (new LeaveLedgerModel($db))->history($employee, $year)),
            'leaveRequests' => array_map(fn (array $request): array => $presenter->selfServiceRequest($request, $today, $requestId !== null),
                (new LeaveRequestModel($db))->own($employee, $requestId)),
            'focused' => $requestId !== null,
            'holidays' => (new LeaveHolidayModel($db))->forBranch($employee, (int) $employee['branch_id'], "$year-01-01", "$year-12-31"),
        ]));
    }

    public function save()
    {
        $db = db_connect();
        $employee = (new EmployeeModel($db))->activeForAccount((int) auth()->id());
        if ($employee === null) {
            return $this->response->setStatusCode(403)->setBody('Employee leave access is unavailable.');
        }
        $year = LeavePresenter::year($this->request->getPost('year'), (int) (new DateTimeImmutable('now', new DateTimeZone($employee['timezone'])))->format('Y'));
        $redirect = redirect()->to(site_url('my-leave') . '?year=' . $year);
        $now = new DateTimeImmutable();
        $workflow = new LeaveWorkflow($db);
        try {
            if ($this->input('action') === 'cancel') {
                $workflow->cancel($employee, $this->positive('leave_id'), $this->input('reason'), $now);
                return $redirect->with('admin_notice', 'Leave cancellation saved.');
            }
            $workflow->submit($employee, $this->positive('type_id'), $this->input('start_date'), $this->input('end_date'),
                $this->input('portion'), $this->input('reason'), $this->input('request_key'), $now);
            return $redirect->with('admin_notice', 'Leave request sent for review.');
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Employee leave write failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to save the leave request. Check your requests before retrying.');
        }
    }

    private function input(string $field): string
    {
        $value = $this->request->getPost($field);
        return is_string($value) ? trim($value) : '';
    }

    private function positive(string $field): int
    {
        $id = filter_var($this->request->getPost($field), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new DomainException('Select a valid leave record.');
        }
        return $id;
    }
}
