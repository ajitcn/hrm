<?php

namespace App\Modules\Leave\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Models\LeaveLedgerModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Leave\Services\LeaveBalances;
use App\Modules\Leave\Services\LeaveConfiguration;
use App\Modules\Leave\Services\LeavePresenter;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class LeaveSetupController extends LeaveController
{
    private const TYPE_STATUSES = ['Active', 'Archived'];

    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->authorizeBalances($companyId);
            $path = "organization/$companyId/leave/setup";
            $url = site_url($path);
            $requestedView = $this->request->getGet('view');
            // Existing balance links use only employee and year.
            $view = match ($requestedView) {
                'types', 'balances' => $requestedView,
                default => $branches !== null || $this->request->getGet('employee') !== null || $this->request->getGet('year') !== null ? 'balances' : 'types',
            };
            if ($view === 'types' && $branches !== null) {
                return $this->denied();
            }
            $data = $view === 'types' ? $this->types($scope, $path) : $this->balances($org, $scope, $url, $branches);
        } catch (DomainException) {
            return $this->denied();
        }

        return $this->leavePage($org, $permissions, 'org_leave_setup', $data + [
            'path' => $path, 'recordView' => $view,
            'tabs' => [
                ...($branches === null ? [['label' => 'Leave types', 'href' => $url, 'current' => $view === 'types']] : []),
                ...($branches === null ? [['label' => 'Policy rules', 'href' => site_url("organization/$companyId/leave/policies"), 'current' => false]] : []),
                ['label' => 'Employee balances', 'href' => $data['balanceUrl'] ?? $url . '?view=balances', 'current' => $view === 'balances'],
            ],
        ]);
    }

    private function types(array $scope, string $path): array
    {
        $types = (new LeaveTypeModel())->listForOrganization($scope);
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), self::TYPE_STATUSES);
        $rows = $editors = [];
        foreach ($types as $type) {
            $active = $type['archived_at'] === null;
            $status = $active ? 'Active' : 'Archived';
            if (! RecordQuery::applies($filters, $type['name'], $status)) {
                continue;
            }
            $action = $active ? 'archive' : 'restore';
            $editorId = $action . '-leave-type-' . $type['id'];
            $label = $active ? 'Archive type' : 'Restore type';
            $editors[] = ['id' => (string) $type['id'], 'name' => $type['name']] + compact('action', 'editorId', 'label');
            $opening = $type['opening_units'] === null ? '' : LeaveBalances::days((int) $type['opening_units']);
            $actions = [];
            if ($active && $type['balance_required']) {
                $openingEditor = 'opening-leave-type-' . $type['id'];
                $actions[] = ['label' => 'Edit opening balance', 'href' => '#' . $openingEditor, 'editor' => true, 'icon' => 'edit'];
                $editors[] = [
                    'id' => (string) $type['id'], 'name' => $type['name'], 'action' => 'opening',
                    'editorId' => $openingEditor, 'label' => 'Edit opening balance', 'days' => $opening,
                ];
            }
            $actions[] = [
                'label' => $label, 'href' => '#' . $editorId, 'editor' => true, 'quiet' => true, 'compact' => true,
                'ariaLabel' => ucfirst($action) . ' ' . $type['name'],
            ];
            $rows[] = [
                'name' => $type['name'],
                'cells' => [$type['balance_required'] ? 'Required' : 'Optional',
                    $opening === '' ? '—' : $opening . ' days', ['badge' => $status, 'active' => $active]],
                'actions' => $actions,
            ];
        }
        return [
            'filters' => $filters,
            'searchForm' => $filters + [
                'path' => $path, 'resetUrl' => site_url($path), 'label' => 'Leave type name',
                'statuses' => self::TYPE_STATUSES,
                'activeCount' => (int) ($filters['q'] !== '') + (int) ($filters['status'] !== ''),
            ],
            'primaryRecordAction' => ['label' => 'Add leave type', 'href' => '#leave-type-form', 'icon' => 'plus', 'editor' => true],
            'typeEditors' => $editors,
            'typeCollection' => [
                'key' => 'leave-types', 'heading' => 'Leave types', 'columns' => ['Balance', 'Default opening days', 'Status'], 'rows' => $rows,
                'meta' => RecordQuery::countLabel(count($rows), count($types), 'leave type', 'leave types'),
                'empty' => $types === [] ? 'No leave types have been configured.' : 'No leave types match these filters.',
            ],
        ];
    }

    private function balances(array $org, array $scope, string $url, ?array $branches): array
    {
        $db = db_connect();
        $employees = new EmployeeModel($db);
        $employeeId = filter_var($this->request->getGet('employee'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $employee = $employeeId > 0 ? $employees->requireInOrganization($scope, $employeeId, true, $branches) : null;
        $employeeOptions = array_column(array_filter(
            $employees->listForOrganization($scope, $branches), static fn (array $row): bool => (bool) $row['active'],
        ), 'name', 'id');
        $defaultYear = $this->year($org, null);
        $year = LeavePresenter::year($this->request->getGet('year'), $defaultYear);
        $balanceTypes = array_filter((new LeaveTypeModel($db))->listForOrganization($scope, true), static fn (array $type): bool => (bool) $type['balance_required']);
        $canAdjust = $employee !== null && $balanceTypes !== [] && (int) $employee['user_id'] !== (int) auth()->id();
        $context = $employee === null ? (string) $year : $employee['name'] . ' · ' . $year;
        $presenter = new LeavePresenter();
        $balanceFilters = array_filter(['employee' => $employeeId, 'year' => $year === $defaultYear ? 0 : $year]);
        return compact('year', 'employeeId', 'employeeOptions', 'balanceTypes', 'canAdjust') + [
            'activeFilterCount' => count($balanceFilters),
            'balanceUrl' => $url . '?' . http_build_query(['view' => 'balances'] + $balanceFilters),
            'resetUrl' => $url . '?view=balances',
            'primaryRecordAction' => $canAdjust ? ['label' => 'Adjust balance', 'href' => '#leave-balance-adjustment', 'editor' => true] : null,
            'balanceCollection' => $presenter->adminBalances(
                $employee ? (new LeaveBalances($db))->overview($employee, $year) : [], $context, $employee !== null,
            ),
            'ledgerCollection' => $employee ? $presenter->adminLedger((new LeaveLedgerModel($db))->history($employee, $year)) : null,
            'key' => $canAdjust ? bin2hex(random_bytes(16)) : '',
        ];
    }

    public function save(int $companyId)
    {
        $action = $this->input('action');
        try {
            [$org, $scope] = $action === 'adjust' ? $this->authorizeBalances($companyId) : $this->authorizeManagement($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $year = $this->year($org, $this->request->getPost('year'));
        $employee = filter_var($this->request->getPost('employee'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $query = ['year' => $year, 'employee' => $employee];
        if ($action !== 'adjust' && $this->input('return_view') === 'types') {
            $filters = RecordQuery::filters($this->request->getPost('return_q'), $this->request->getPost('return_status'), self::TYPE_STATUSES);
            $query = ['view' => 'types'] + array_filter($filters, static fn ($value): bool => $value !== '');
        }
        $url = $action === 'opening' && $this->input('return_view') === 'settings'
            ? site_url("organization/$companyId/settings")
            : site_url("organization/$companyId/leave/setup") . '?' . http_build_query($query);
        $db = db_connect();
        $actor = (int) auth()->id();
        return $this->leaveChange($url, function () use ($db, $org, $scope, $actor, $employee, $year, $action): string {
            $config = new LeaveConfiguration($db);
            if ($action === 'adjust') {
                if (LeavePresenter::year($this->request->getPost('year'), 0) === 0) {
                    throw new DomainException('Choose a valid balance year.');
                }
                (new LeaveBalances($db))->adjust($org, $scope, $actor, $employee, $this->number('type_id') ?? 0,
                    $year, $this->input('days'), $this->input('reason'), $this->input('request_key'));
                return 'Leave balance adjustment recorded.';
            }
            if (in_array($action, ['archive', 'restore'], true)) {
                $config->archiveType($org, $scope, $actor, $this->number('type_id') ?? 0, $action === 'archive');
                return 'Leave type updated.';
            }
            if ($action === 'opening') {
                $config->saveOpeningDefaults($org, $scope, $actor, $this->request->getPost('opening_defaults'));
                return 'Opening leave defaults saved.';
            }
            if (! in_array($action, ['', 'create'], true)) {
                throw new DomainException('Choose a valid leave setup action.');
            }
            $days = $this->request->getPost('opening_days') ?? '';
            $config->createType($org, $scope, $actor, $this->input('name'), $this->input('tracked') === '1',
                is_string($days) ? trim($days) : throw new DomainException('Enter valid opening leave days.'));
            return 'Leave type saved.';
        });
    }

    private function year(array $org, mixed $input): int
    {
        return LeavePresenter::year($input, (int) (new DateTimeImmutable('now', new DateTimeZone($org['timezone'])))->format('Y'));
    }
}
