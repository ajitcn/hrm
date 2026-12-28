<?php

namespace App\Modules\Attendance\Controllers;

use App\Controllers\BaseController;
use App\Modules\Attendance\Services\Attendance as AttendanceService;
use App\Modules\Attendance\Services\MissedCheckout;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DomainException;

final class Attendance extends BaseController
{
    public function tapIn()
    {
        return $this->record('in', 'Tap In recorded.');
    }

    public function tapOut()
    {
        return $this->record('out', 'Tap Out recorded.');
    }

    public function emergencyReport()
    {
        return $this->record('emergency-report', 'Work report saved.');
    }

    private function record(string $action, string $notice)
    {
        $time = new DateTimeImmutable('now');
        $service = new AttendanceService(db_connect());
        $employee = $service->employee((int) auth()->id());
        if ($employee === null) {
            return $this->response->setStatusCode(403)->setBody('Employee attendance access has not been assigned.');
        }
        $key = $this->request->getPost('request_key');
        if (! is_string($key) || ! preg_match('/\\A[a-f0-9]{32}\\z/', $key)) {
            return redirect()->to(site_url('my-attendance'))->with('attendance_error', 'Refresh the page and try again.');
        }

        try {
            if ($action === 'in') {
                $branch = $this->request->getPost('work_branch_id');
                $workBranch = $branch === null ? null : $this->requiredId('work_branch_id', 'Select an available work branch.');
                $service->tapIn($employee, $key, $time, $workBranch, $this->reportedLocation());
            } else {
                $sessionId = $this->requiredId('session_id', 'Select your open attendance session.');
                if ($action === 'out') {
                    $report = $this->request->getPost('report') ?? '';
                    if (! is_string($report)) {
                        throw new DomainException('Enter the work summary as text.');
                    }
                    $service->tapOut(
                        $employee, $sessionId, $key, trim($report), $time, $this->reportedLocation(),
                        $this->request->getPost('task_update_ids') ?? [],
                    );
                } else {
                    $report = $this->request->getPost('report');
                    $service->emergencyReport($employee, $sessionId, is_string($report) ? trim($report) : '', $time);
                }
            }
        } catch (MissedCheckout $exception) {
            return redirect()->to(MissedCheckout::requestUrl($exception->sessionId));
        } catch (DomainException $exception) {
            return redirect()->to(site_url('my-attendance'))->with('attendance_error', $exception->getMessage());
        } catch (DatabaseException $exception) {
            log_message('error', 'Attendance write failed (database code {code}).', ['code' => $exception->getCode()]);
            return redirect()->to(site_url('my-attendance'))->with('attendance_error', 'The attendance update could not be confirmed. Check your current status before retrying.');
        }

        return redirect()->to(site_url('my-attendance'))->with('attendance_notice', $notice);
    }

    private function reportedLocation(): array
    {
        return [
            'latitude' => $this->request->getPost('location_latitude'),
            'longitude' => $this->request->getPost('location_longitude'),
            'accuracy_m' => $this->request->getPost('location_accuracy_m'),
        ];
    }

    private function requiredId(string $field, string $message): int
    {
        $id = filter_var($this->request->getPost($field), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new DomainException($message);
        }
        return $id;
    }
}
