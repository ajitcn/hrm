<?php

namespace App\Modules\Performance\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Performance\Models\PerformanceReviewModel;
use App\Modules\Performance\Services\PerformancePresenter;
use App\Modules\Performance\Services\PerformanceRating;
use App\Modules\Performance\Services\PerformanceReviewers;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PerformanceDirectoryController extends PerformanceController
{
    public function index(int $company)
    {
        try {
            $data = $this->access($company, 'view');
        } catch (DomainException) {
            return $this->denied();
        }
        $current = (int) (new DateTimeImmutable('today', new DateTimeZone($data['org']['timezone'])))->format('Y');
        $year = RecordQuery::positiveId($this->request->getGet('year')) ?? $current;
        $year = $year < 2000 || $year > $current ? $current : $year;
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), PerformanceRating::STATES);
        $filters['employee_number'] = mb_substr(RecordQuery::search($this->request->getGet('employee_number')), 0, 40);
        $status = array_search($filters['status'], PerformanceRating::STATES, true) ?: '';
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $model = new PerformanceReviewModel();
        [$reviews, $total] = $model->directory($data['scope'], $year, $status, $filters['q'], $page, $filters['employee_number'], $data['branches']);
        $reviews = (new PerformanceReviewers(db_connect()))->withLabels($data['scope'], $reviews);
        $path = "organization/$company/performance";
        $actor = (int) auth()->id();
        $canSubmit = in_array('performance_create', $data['permissions'], true);
        $canApprove = in_array('performance_approve', $data['permissions'], true) && in_array('payroll_inputs', $data['permissions'], true);
        $ratingBranches = AdminAccess::branchesFor(AdminAccess::organizationAccess($actor, $data['org']), 'performance_create');
        $employees = $canSubmit ? $model->employees($data['scope'], $actor, AdminAccess::intersectBranches($data['branches'], $ratingBranches)) : [];
        foreach ($employees as &$employee) {
            $employee['label'] = implode(' · ', array_filter([
                $employee['name'], $employee['employee_number'], $employee['branch'],
            ], static fn (?string $part): bool => $part !== null && $part !== ''));
        }
        unset($employee);
        $ratingNotice = match (true) {
            ! $canSubmit => 'Your role needs Performance reviews → Submit ratings to add a rating.',
            $employees === [] => 'Ratings require another active employee. Employees awaiting account setup become eligible after activation.',
            default => null,
        };
        $result = (new PerformancePresenter())->directory($path, $company, $year, $current, $filters, $page, $total, $reviews, $actor, $canSubmit, $canApprove);
        return $this->performancePage($data + $result + compact('employees', 'path', 'ratingNotice') + [
            'primaryRecordAction' => $employees === [] ? null : [
                'label' => 'Add yearly rating', 'href' => '#choose-performance-employee', 'editor' => true, 'icon' => 'plus',
            ],
        ], 'directory', 'Performance reviews');
    }

    public function employee(int $company)
    {
        try {
            $data = $this->access($company, 'create');
            $employee = (new EmployeeModel())->requireInOrganization($data['scope'], RecordQuery::positiveId($this->request->getGet('employee')), true, $data['branches']);
            if ((int) $employee['user_id'] === (int) auth()->id()) {
                return redirect()->to(site_url("organization/$company/performance"))
                    ->with('admin_error', 'Choose a different employee for this rating.');
            }
        } catch (DomainException) {
            return $this->denied();
        }
        return redirect()->to(site_url("organization/$company/employees/{$employee['id']}/performance") . '#performance-new');
    }
}
