<?php

namespace App\Modules\Attendance\Controllers;

use App\Modules\Attendance\Services\AttendanceCorrections;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Organizations\Controllers\OrganizationController;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DomainException;

final class AttendanceResolutionController extends OrganizationController
{
    public function submit(int $companyId)
    {
        try {
            [$org, $scope, , $branches] = $this->authorize($companyId, 'attendance_review');
            if ($this->input('batch') === '1') {
                $redirect = redirect()->to(site_url("organization/$companyId/attendance/register") . '?view=grid');
                try {
                    (new AttendanceCorrections(db_connect()))->proposeBatch($org, $scope, $branches, (int) auth()->id(),
                        $this->request->getPost('sessions'), $this->input('in'), $this->input('out'), $this->input('reason'));
                    return $redirect->with('admin_notice', 'Selected corrections submitted.');
                } catch (DomainException $error) {
                    return $redirect->with('admin_error', $error->getMessage());
                }
            }
            $branch = $this->number('branch');
            $date = $this->input('date');
            if (! $branch || ($branches !== null && ! in_array($branch, $branches, true)) || ! AttendanceDates::validDate($date)) {
                return $this->denied();
            }
        } catch (DomainException) {
            return $this->denied();
        }

        $month = $this->input('origin') === 'month';
        $url = site_url("organization/$companyId/attendance" . ($month ? '/month-end' : ''));
        $redirect = redirect()->to($url . '?' . http_build_query(['branch' => $branch] +
            ($month ? ['month' => substr($date, 0, 7)] : ['date' => $date])));
        try {
            $status = (new AttendanceCorrections(db_connect()))->proposeTimes(
                $org, $scope, (int) auth()->id(), $this->number('employee') ?? 0, $this->number('session') ?? 0,
                $branch, $date, $this->input('in'), $this->input('out'), $this->input('reason'), $this->input('key'),
                new DateTimeImmutable(), $this->input('original_out')
            );
            return $redirect->with('admin_notice', match ($status) {
                'approved' => 'Attendance corrected. The updated times are in effect.',
                'pending' => 'Times submitted for review.',
                default => 'This correction was already processed. Check its history.',
            });
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Attendance proposal failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to submit times. Check the correction inbox before retrying.');
        }
    }
}
