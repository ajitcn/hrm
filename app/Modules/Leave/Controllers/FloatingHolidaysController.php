<?php

namespace App\Modules\Leave\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Models\FloatingHolidayModel;
use App\Modules\Leave\Models\FloatingHolidayPickModel;
use App\Modules\Leave\Services\FloatingHolidays;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class FloatingHolidaysController extends OrganizationRecordController
{
    public function index(?int $company = null)
    {
        try {
            [$scope, $org, $permissions, $allowedBranches] = $this->access($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = $company === null ? 'my-floating-holidays' : "organization/$company/leave/floating-holidays";
        $today = new DateTimeImmutable('today', new DateTimeZone(($org ?? $scope)['timezone']));
        $year = (int) $today->format('Y');
        $q = RecordQuery::search($this->request->getGet('q'));
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $range = $this->yearRange($this->request->getGet() ?? []);
        $yearLabel = $this->yearLabel($range, $year);
        $showDefaultYear = $range['error'] === null && $range['from'] === null && $range['to'] === null;
        $yearInputs = $showDefaultYear ? ['from' => $year, 'to' => $year] : $range;
        $filterFields = [
            'from_year' => $range['from'],
            'to_year' => $range['to'],
        ];
        $filterFields = array_map('strval', array_filter(
            $filterFields + ['q' => $q], static fn ($value): bool => $value !== null && $value !== '',
        ));
        $holidays = new FloatingHolidayModel();
        $total = 0;
        $options = [];
        if ($range['error'] === null) {
            $branch = $org === null ? (int) $scope['branch_id'] : null;
            if ($range['from'] !== null || $range['to'] !== null) {
                $query = $holidays->optionsInYears($scope, $range['from'], $range['to'], $branch, $allowedBranches);
            } else {
                $query = $holidays->optionsInYears($scope, $year, $year, $branch, $allowedBranches);
            }
            if ($q !== '') {
                $query->like('name', $q);
            }
            $total = $query->countAllResults(false);
            $options = $query->get(25, ($page - 1) * 25)->getResultArray();
        }
        $model = new FloatingHolidayPickModel();
        $counts = $org === null ? [] : $model->optionTotals($scope, array_column($options, 'id'), $allowedBranches);
        $selectedByYear = $choices = [];
        if ($org === null && $range['error'] === null) {
            $years = array_unique(array_map(static fn (array $option): int => (int) substr($option['work_date'], 0, 4), $options));
            if ($range['from'] === $range['to']) {
                $years = [$range['from'] ?? $year];
            }
            $selectedByYear = array_fill_keys($years, 0);
            foreach ($model->forYears($scope, $years) as $choice) {
                $choices[$choice['work_date']] = $choice;
                $selectedByYear[(int) $choice['year']]++;
            }
            ksort($selectedByYear);
        }
        $branches = $org === null ? [] : array_filter((new OrganizationReadModel())->branches($scope, $allowedBranches),
            static fn (array $branch): bool => $branch['archived_at'] === null);
        $branchLabels = array_column($branches, 'name', 'id');
        $workflow = $org === null ? new FloatingHolidays(db_connect()) : null;
        $limits = [];
        $rows = [];
        $editors = [];
        foreach ($options as $option) {
            $id = (int) $option['id'];
            $pick = $choices[$option['work_date']] ?? null;
            $selected = $pick !== null && (int) $pick['option_id'] === $id;
            $future = $option['work_date'] > $today->format('Y-m-d');
            $row = ['name' => $option['name'], 'cells' => [['date' => $option['work_date']]]];
            if ($org !== null) {
                $row['cells'][] = (int) $option['branch_key'] === 0 ? 'Entire organization' : ($branchLabels[$option['branch_key']] ?? 'Archived branch');
                $row['cells'][] = (string) ($counts[$id] ?? 0);
                $action = isset($counts[$id]) || ($allowedBranches !== null && (int) $option['branch_key'] === 0) ? null : ['Archive', 'archive', $id];
            } else {
                $date = $option['work_date'];
                $used = $selectedByYear[(int) substr($date, 0, 4)];
                $limit = $future ? ($limits[$date] ??= $workflow->quota($scope, $date)) : 0;
                [$status, $tone] = match (true) {
                    $selected => ['Selected', 'success'],
                    $pick !== null => ['Other holiday selected', 'info'],
                    ! $future => ['Past date', 'neutral'],
                    $limit === 0 => ['Allowance unavailable', 'neutral'],
                    $used >= $limit => ['Allowance used', 'warning'],
                    default => ['Available · ' . ($limit - $used) . ' left', 'info'],
                };
                $row['cells'][] = ['badge' => $status, 'tone' => $tone];
                $action = match (true) {
                    ! $future => null,
                    $selected => ['Withdraw', 'withdraw', (int) $pick['id']],
                    $pick === null && $used < $limit => ['Choose holiday', 'choose', $id],
                    default => null,
                };
            }
            if ($action !== null) {
                [$label, $method, $target] = $action;
                $recordAction = ['label' => $label, 'href' => "#floating-option-$id", 'editor' => true, 'quiet' => true];
                if ($org === null) {
                    $recordAction += [
                        'icon' => $method === 'choose' ? 'plus' : 'restore',
                        'tone' => $method === 'choose' ? 'success' : 'danger',
                        'ariaLabel' => $label . ' · ' . $option['name'],
                        'compact' => true,
                    ];
                }
                $row['actions'] = [$recordAction];
                $editors[] = compact('id', 'label', 'method', 'target') + ['name' => $option['name'], 'date' => $option['work_date']];
            }
            $rows[] = $row;
        }
        $collection = [
            'key' => $org === null ? 'my-floating-holidays' : 'floating-holidays',
            'heading' => "Floating holidays · $yearLabel", 'nameColumn' => 'Holiday', 'rows' => $rows,
            'columns' => $org === null ? ['Date', 'Selection'] : ['Date', 'Available to', 'Selections'],
            'meta' => RecordQuery::countLabel(count($rows), $total, 'option', 'options'),
            'empty' => $range['error'] !== null ? 'Adjust the year range to see floating holidays.' : 'No floating holidays match the filters.',
            'responsiveRows' => true,
        ];
        if ($org === null) {
            $collection += [
                'identityIcon' => 'calendar',
                'cardView' => 'App\Modules\Leave\Views\my_floating_holiday_card',
            ];
        }
        $feature = 'App\Modules\Leave\Views\floating_holidays';
        $data = compact('path', 'yearLabel', 'range', 'yearInputs', 'q', 'collection', 'editors', 'branches', 'org', 'permissions', 'filterFields', 'selectedByYear') + [
            'canUseCompanyScope' => $allowedBranches === null,
            'pager' => ['page' => $page, 'more' => $page * 25 < $total, 'filters' => $filterFields],
            'activeFilterCount' => (int) ($q !== '') + (int) (isset($filterFields['from_year']) || isset($filterFields['to_year']) || $range['error'] !== null),
            'primaryRecordAction' => $org === null ? null : ['label' => 'Publish option', 'href' => '#floating-new', 'editor' => true, 'icon' => 'plus'],
        ];
        if ($org === null) {
            return $this->selfRecordPage('components/self_record_page', ['title' => 'My floating holidays',
                'feature' => $feature, 'featureData' => $data, 'primaryRecordAction' => null]);
        }
        return $this->page($data + ['section' => 'leave', 'navigationKey' => 'floating-holidays', 'pageTitle' => 'Floating holidays', 'featureView' => $feature]);
    }

    public function publish(int $company)
    {
        try {
            [$scope, $org, , $allowedBranches] = $this->access($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $form = $this->request->getPost() ?? [];
        $date = is_string($form['work_date'] ?? null) ? $form['work_date'] : '';
        $return = $this->returnPath("organization/$company/leave/floating-holidays", $form, $this->validYear(substr($date, 0, 4)));
        return $this->recordWrite($return, static function () use ($scope, $org, $form, $allowedBranches): void {
            (new FloatingHolidays(db_connect()))->publish($scope, $org, (int) auth()->id(), $form, $allowedBranches);
        }, 'Floating holiday option published.');
    }

    public function archive(int $company, int $id)
    {
        try {
            [$scope, , , $allowedBranches] = $this->access($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $return = $this->returnPath("organization/$company/leave/floating-holidays", $this->request->getPost() ?? []);
        return $this->recordWrite($return, function () use ($scope, $id, $allowedBranches): void {
            (new FloatingHolidays(db_connect()))->archive($scope, (int) auth()->id(), $id, $this->request->getPost('reason'), $allowedBranches);
        }, 'Floating holiday archived.');
    }

    private function yearRange(array $input): array
    {
        $hasBounds = array_key_exists('from_year', $input) || array_key_exists('to_year', $input);
        $legacy = $hasBounds ? null : $this->validYear($input['year'] ?? null);
        $rawFrom = $input['from_year'] ?? $legacy;
        $rawTo = $input['to_year'] ?? $legacy;
        $from = $this->validYear($rawFrom);
        $to = $this->validYear($rawTo);
        $error = match (true) {
            ($rawFrom !== null && $rawFrom !== '' && $from === null),
            ($rawTo !== null && $rawTo !== '' && $to === null) => 'Enter years between 1000 and 9999.',
            $from !== null && $to !== null && $from > $to => 'To year must be the same as or later than From year.',
            default => null,
        };
        return compact('from', 'to', 'error');
    }

    private function validYear(mixed $value): ?int
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1000, 'max_range' => 9999]]) ?: null;
    }

    private function yearLabel(array $range, int $year): string
    {
        $from = $range['from'] ?? null;
        $to = $range['to'] ?? null;
        return match (true) {
            $from === $to => (string) ($from ?? $year),
            $from === null => "Through $to",
            $to === null => "From $from",
            default => "{$from}–{$to}",
        };
    }

    private function returnPath(string $path, array $input, ?int $fallback = null): string
    {
        $range = $this->yearRange($input);
        $fields = $range['error'] === null ? array_filter([
            'from_year' => $range['from'],
            'to_year' => $range['to'],
        ], static fn ($value): bool => $value !== null) : [];
        if ($fields === [] && $fallback !== null) {
            $fields['year'] = $fallback;
        }
        $search = RecordQuery::search($input['q'] ?? null);
        if ($search !== '') {
            $fields['q'] = $search;
        }
        return $path . ($fields === [] ? '' : '?' . http_build_query($fields));
    }

    public function choose(int $id)
    {
        return $this->chooseOrWithdraw($id, false);
    }

    public function withdraw(int $id)
    {
        return $this->chooseOrWithdraw($id, true);
    }

    private function chooseOrWithdraw(int $id, bool $withdraw)
    {
        try {
            [$employee] = $this->access(null);
        } catch (DomainException) {
            return $this->denied();
        }
        $return = $this->returnPath('my-floating-holidays', $this->request->getPost() ?? []);
        return $this->recordWrite($return, static function () use ($employee, $id, $withdraw): void {
            $workflow = new FloatingHolidays(db_connect());
            if ($withdraw) {
                $workflow->withdraw($employee, (int) auth()->id(), $id);
            } else {
                $workflow->choose($employee, (int) auth()->id(), $id);
            }
        }, $withdraw ? 'Holiday choice withdrawn.' : 'Holiday selected.');
    }

    private function access(?int $company): array
    {
        if ($company !== null) {
            [$org, $scope, $permissions] = $this->authorize($company, 'leave');
            $actor = (int) auth()->id();
            $access = AdminAccess::organizationAccess($actor, $org);
            if (array_diff(['leave', 'leave_manage'], $access['company']) === []) {
                return [$scope, $org, $permissions, null];
            }
            [, , , $branches] = $this->authorize($company, 'floating_holidays');
            return [$scope, $org, $permissions, $branches];
        }
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id()) ?? throw new DomainException('Employee access denied.');
        return [$employee, null, [], null];
    }
}
