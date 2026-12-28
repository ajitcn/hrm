<?php

namespace App\Modules\Employees\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Services\EmployeeLifecycleLists;
use App\Modules\Employees\Services\ProbationReview;
use App\Modules\Employees\Services\ProbationReviewPresenter;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class ProbationReviewController extends EmployeeRecordController
{
    public function index(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId);
        } catch (DomainException) {
            return $this->denied();
        }

        $employee = $data['employee'];
        $branch = (new OrganizationReadModel())->activeBranch($data['scope'], (int) $employee['branch_id']);
        $today = new DateTimeImmutable('today', new DateTimeZone($branch['timezone'] ?? $data['org']['timezone']));
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        $history = (new EmployeeHistoryModel())->probationHistory($employee);
        $state = ProbationReview::state($profile, $history[0] ?? null, $today);
        $rows = [];
        foreach ($history as $event) {
            $confirmed = $event['kind'] === 'probation_confirmed';
            $decision = json_decode($event['details'], true, flags: JSON_THROW_ON_ERROR);
            $rows[] = [
                'name' => $confirmed ? 'Confirmed' : 'Extended',
                'cells' => [
                    ['date' => $event['effective_date']],
                    isset($decision['next_review_date'])
                        ? $decision['previous_review_date'] . ' → ' . $decision['next_review_date'] : '',
                    $decision['reason'],
                ],
            ];
        }

        $path = "organization/$companyId/employees/$employeeId/probation";
        $editor = $branch === null ? null : ProbationReviewPresenter::editor($employee, $state, $today, (int) auth()->id(), $path);
        $collection = [
            'key' => 'employee-probation-history', 'heading' => 'Decision history', 'nameColumn' => 'Decision',
            'columns' => ['Effective date', 'Review date change', 'Reason'], 'rows' => $rows, 'readOnly' => true, 'responsiveRows' => true,
            'meta' => RecordQuery::countLabel(count($rows), count($rows), 'decision', 'decisions'),
            'empty' => 'No probation decisions yet.',
        ];
        return $this->employeePage($data + [
            'navigationKey' => 'probation-reviews',
            'state' => $state,
        ] + compact('collection', 'editor') + $this->sectionSummary($data, 'probation', display: [
            'links' => [['label' => 'Probation reviews', 'href' => site_url("organization/$companyId/employees/probation"), 'icon' => 'list']],
        ]), 'probation_review');
    }

    public function save(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId);
        } catch (DomainException) {
            return $this->denied();
        }

        $action = $this->input('action');
        $returnPath = $this->input('return_to') === 'probation-list'
            ? EmployeeLifecycleLists::probationReturnPath($companyId, $this->request->getPost() ?? [])
            : "organization/$companyId/employees/$employeeId/probation";
        return $this->employeeChange(
            $returnPath,
            fn () => (new ProbationReview(db_connect()))->decide(
                $data['scope'], $employeeId, (int) auth()->id(), $action, $this->input('reason'),
                $this->input('next_review_date'), $this->input('version'),
            ),
            $action === 'confirm' ? 'Probation confirmed.' : 'Probation extended.',
        );
    }
}
