<?php

namespace App\Modules\Performance\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Payroll\Models\EmployeePayrollProfileModel;
use App\Modules\Performance\Models\PerformanceReviewModel;
use App\Modules\Performance\Services\AnnualPerformance;
use App\Modules\Performance\Services\PerformancePresenter;
use App\Modules\Performance\Services\PerformanceReviewers;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeePerformanceController extends PerformanceController
{
    public function index(int $company, int $id)
    {
        try {
            $data = $this->access($company, 'view');
            $employee = (new EmployeeModel())->requireInOrganization($data['scope'], $id, branches: $data['branches']);
        } catch (DomainException) {
            return $this->denied();
        }
        $data['employee'] = $employee;
        $actor = (int) auth()->id();
        $data['permissions'] = AdminAccess::permissionsForBranch(AdminAccess::organizationAccess($actor, $data['org']), (int) $employee['branch_id']);
        $canSeePay = in_array('payroll_inputs', $data['permissions'], true);
        $canAct = $employee['active'] && (int) $employee['user_id'] !== $actor;
        $canRate = $canAct && in_array('performance_create', $data['permissions'], true);
        $canDecide = $canAct && $canSeePay && in_array('performance_approve', $data['permissions'], true);
        $ratingNotice = match (true) {
            ! $employee['active'] => 'Activate this employee before adding a rating.',
            (int) $employee['user_id'] === $actor => 'A different authorized user must submit your performance rating.',
            ! $canRate => 'Your role needs Performance reviews → Submit ratings to add a rating.',
            default => null,
        };
        $salary = $canSeePay ? (new EmployeeSalaryModel())->historyForEmployee($employee) : [];
        $path = "organization/$company/employees/$id/performance";
        $today = new DateTimeImmutable('today', new DateTimeZone($data['org']['timezone']));
        $model = new PerformanceReviewModel();
        $routingReady = $model->reviewerSelectionAvailable();
        $reviewers = new PerformanceReviewers(db_connect());
        $reviews = $reviewers->withLabels($data['scope'], $model->history($data['scope'], $id));
        $profiles = $canDecide ? array_column((new EmployeePayrollProfileModel())->forEmployee($employee), null, 'id') : [];
        $reviewerChoices = $canRate && $routingReady
            ? $reviewers->choices($data['org'], $data['scope'], (int) $employee['user_id'], (int) $employee['branch_id']) : [];
        $account = auth()->user();
        $selfReviewerEnabled = isset($reviewerChoices[$actor]);
        unset($reviewerChoices[$actor]);
        $selfReviewerLabel = ($account->username ?: $account->email) . ($selfReviewerEnabled ? ' (you)' : ' (you, approval permission required)');
        $feature = (new PerformancePresenter())->employee(
            $path, $reviews, $salary, $profiles, $actor, $canSeePay, $canRate, $canDecide, $today, $data['org']['currency'],
        );
        $back = ['label' => 'Performance reviews', 'href' => site_url("organization/$company/performance"), 'quiet' => true];
        return $this->performancePage($data + $feature + $this->sectionSummary($data, 'performance')
            + compact('ratingNotice', 'routingReady', 'reviewerChoices', 'selfReviewerLabel', 'selfReviewerEnabled', 'actor') + [
            'primaryRecordAction' => $canRate ? ['label' => 'Add yearly rating', 'href' => '#performance-new', 'editor' => true, 'icon' => 'plus'] : $back,
            'secondaryRecordActions' => $canRate ? [$back] : [],
        ], 'employee', 'Performance & yearly increment');
    }

    public function submit(int $company, int $id)
    {
        try {
            $data = $this->access($company, 'create');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->writeReview("organization/$company/employees/$id/performance",
            fn () => (new AnnualPerformance(db_connect()))->submit($data['scope'], $id, (int) auth()->id(), $this->request->getPost()),
            'Rating submitted for approval.');
    }

    public function decide(int $company, int $id, int $review)
    {
        try {
            $data = $this->access($company, 'approve');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->writeReview("organization/$company/employees/$id/performance",
            fn () => (new AnnualPerformance(db_connect()))->decide($data['scope'], $id, $review, (int) auth()->id(), $this->request->getPost()),
            'Review decision saved.');
    }
}
