<?php

namespace App\Modules\Leave\Controllers;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Leave\Services\LeaveCredits;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DateTimeImmutable;
use DomainException;

final class LeaveCreditsController extends LeaveController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $allowedBranches] = $this->authorizeBalances($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $actor = (int) auth()->id();
        $branches = array_column(array_filter(
            (new OrganizationReadModel($db))->branches($scope, $allowedBranches), static fn (array $branch): bool => $branch['archived_at'] === null,
        ), 'name', 'id');
        $employees = [];
        foreach ((new EmployeeModel($db))->listForOrganization($scope, $allowedBranches) as $employee) {
            if (! $employee['active'] || (int) $employee['user_id'] === $actor || ! isset($branches[$employee['branch_id']])) {
                continue;
            }
            $label = [$employee['name'], $employee['employee_number'] ?? '', $branches[$employee['branch_id']]];
            $employees[(int) $employee['id']] = implode(' · ', array_filter($label, static fn ($value): bool => $value !== ''));
        }
        $types = array_column(array_filter((new LeaveTypeModel($db))->listForOrganization($scope, true),
            static fn (array $row): bool => (bool) $row['balance_required']), 'name', 'id');
        $postings = [
            'accrual' => [
                'heading' => 'Leave accrual', 'label' => 'Post accrual', 'field' => 'Accrual month', 'type' => 'month',
                'summary' => 'Post a monthly accrual or an annual grant under the applicable leave rule.',
                'hint' => 'Choose a completed month for monthly accrual or January for an annual grant.',
            ],
            'carry' => [
                'heading' => 'Year-end carry forward', 'label' => 'Close year and carry forward', 'rowLabel' => 'Carry forward',
                'field' => 'Balance year to close', 'type' => 'number',
                'summary' => 'Close the previous balance year and apply the carry-forward rule.',
                'hint' => 'Choose the immediately preceding balance year. Days outside the configured carry-forward allowance expire.',
            ],
            'comp_off' => [
                'heading' => 'Compensatory time off', 'label' => 'Credit comp-off', 'field' => 'Eligible work date', 'type' => 'date',
                'summary' => 'Credit compensatory leave for eligible work recorded in Attendance.',
                'hint' => 'Choose the work date. Eligibility uses completed attendance and recorded breaks.',
            ],
        ];
        $canPost = $employees !== [] && $types !== [];
        $rows = [];
        foreach ($canPost ? $postings : [] as $key => $posting) {
            $rows[] = [
                'name' => $posting['heading'], 'cells' => [$posting['summary']],
                'actions' => [[
                    'label' => $posting['rowLabel'] ?? $posting['label'], 'href' => '#leave-credit-' . $key,
                    'editor' => true, 'quiet' => true, 'compact' => true,
                ]],
            ];
        }
        return $this->leavePage($org, $permissions, 'org_leave_credits', [
            'path' => "organization/$companyId/leave/credits", 'employees' => $employees, 'types' => $types,
            'postings' => $canPost ? $postings : [],
            'postingScope' => ['Eligible employees' => (string) count($employees), 'Balance-tracked leave types' => (string) count($types)],
            'primaryRecordAction' => $canPost ? ['label' => 'Post accrual', 'href' => '#leave-credit-accrual', 'editor' => true, 'icon' => 'plus'] : null,
            'collection' => [
                'key' => 'leave-credit-actions', 'heading' => 'Credit actions', 'nameColumn' => 'Posting',
                'columns' => ['When to use'], 'meta' => null, 'rows' => $rows, 'responsiveRows' => true,
                'empty' => match (true) {
                    $employees === [] && $types === [] => 'An eligible employee and a balance-tracked leave type are needed to post credits.',
                    $employees === [] => 'No eligible employees are available to post leave credits for.',
                    default => 'Add an active, balance-tracked leave type in Leave types & balances to post credits.',
                },
            ],
        ]);
    }

    public function save(int $companyId)
    {
        try {
            [$org, $scope] = $this->authorizeBalances($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->leaveChange(site_url("organization/$companyId/leave/credits"), fn (): string => (new LeaveCredits(db_connect()))->post(
            $org, $scope, (int) auth()->id(), $this->number('employee') ?? 0, $this->number('type_id') ?? 0,
            $this->input('action'), $this->input('period'), $this->input('reason'), new DateTimeImmutable(),
        ));
    }
}
