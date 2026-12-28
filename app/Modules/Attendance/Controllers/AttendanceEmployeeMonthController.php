<?php

namespace App\Modules\Attendance\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\AttendanceMonthModel;
use App\Modules\Attendance\Services\AttendanceEmployeeMonthPresenter;
use App\Modules\Attendance\Services\AttendanceMonthReview;
use App\Modules\Attendance\Services\AttendanceRegister;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Reports\Services\ExcelReport;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class AttendanceEmployeeMonthController extends OrganizationController
{
    public function index(int $company)
    {
        return $this->verification($company, false);
    }

    public function export(int $company)
    {
        return $this->verification($company, true);
    }

    private function verification(int $company, bool $download)
    {
        try {
            [$org, $scope, $permissions, $allowedBranches] = $this->authorize($company, 'attendance');
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $branches = array_column((new AttendanceMonthModel($db))->branches($scope, $allowedBranches), null, 'id');
        $requestedBranch = $this->request->getGet('branch');
        $branch = RecordQuery::positiveId($requestedBranch);
        if ($requestedBranch !== null && $requestedBranch !== '' && ($branch === null || ! isset($branches[$branch]))) {
            return $this->denied();
        }
        $zone = $branches[$branch]['timezone'] ?? $org['timezone'];
        $now = new DateTimeImmutable();
        $defaultMonth = $now->setTimezone(new DateTimeZone($zone))->format('Y-m');
        $selected = $this->request->getGet('month') ?? $defaultMonth;
        $base = "organization/$company/attendance";
        $path = "$base/verification";
        try {
            $month = AttendanceMonthReview::start(is_string($selected) ? $selected : '', $zone);
        } catch (DomainException $error) {
            if ($download) {
                return $this->response->setStatusCode(422)->setHeader('Cache-Control', 'no-store')->setBody(esc($error->getMessage()));
            }
            return redirect()->to(site_url($path) . ($branch === null ? '' : '?' . http_build_query(['branch' => $branch])))
                ->with('admin_error', $error->getMessage());
        }
        $period = ['from' => $month->format('Y-m-01'), 'to' => $month->format('Y-m-t')];
        $rows = (new AttendanceRegister($db))->rows($scope, $branch === null ? $branches : [$branch => $branches[$branch]], $period, $now);
        $filters = RecordQuery::filters(
            $this->request->getGet('q'),
            $this->request->getGet('status'),
            array_keys(AttendanceEmployeeMonthPresenter::VERIFICATION_FILTERS),
        );
        $presenter = new AttendanceEmployeeMonthPresenter();
        if ($download) {
            try {
                $workbook = (new ExcelReport())->render(
                    AttendanceEmployeeMonthPresenter::EXCEL_COLUMNS,
                    $presenter->excelRows($rows, $month, $filters),
                );
            } catch (DomainException $error) {
                return $this->response->setStatusCode(422)->setHeader('Cache-Control', 'no-store')->setBody(esc($error->getMessage()));
            }
            (new Administration($db))->record((int) auth()->id(), 'attendance_employee_verification.exported', $company,
                $scope + ['branch_id' => $branch], null, [
                    'month' => $month->format('Y-m'), 'search_applied' => $filters['q'] !== '',
                ] + ($filters['status'] === '' ? [] : ['status' => $filters['status']]));
            $file = 'employee-attendance-verification-' . $month->format('Y-m') . '.xlsx';
            return $this->response->download($file, $workbook, true)->setHeader('Cache-Control', 'private, no-store');
        }
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $data = $presenter->directory($rows, $path, "$base/register", $month, $branches, $branch, $filters, $page);
        return $this->page($data + compact('org', 'permissions') + [
            'section' => 'attendance', 'navigationKey' => 'attendance-verification', 'pageTitle' => 'Employee attendance verification',
            'featureView' => 'App\Modules\Attendance\Views\attendance_employee_month',
            'primaryRecordAction' => $data['export'],
            'activeFilterCount' => (int) ($selected !== $defaultMonth) + (int) ($branch !== null)
                + (int) ($filters['q'] !== '') + (int) ($filters['status'] !== ''),
            'monthEndUrl' => site_url("$base/month-end") . '?' . http_build_query(['month' => $selected] + ($branch === null ? [] : ['branch' => $branch])),
        ]);
    }
}
