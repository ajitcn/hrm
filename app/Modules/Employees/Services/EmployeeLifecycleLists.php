<?php

namespace App\Modules\Employees\Services;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeNumberModel;
use App\Modules\Employees\Models\EmployeeOffboardingModel;
use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class EmployeeLifecycleLists
{
    private const PROBATION_VIEWS = [
        'under' => 'Under probation', 'today' => 'Due today', 'overdue' => 'Overdue',
        'confirmed' => 'Confirmed', 'open' => 'Open reviews',
    ];
    private const STARTER_VIEWS = ['all' => 'All starters', 'week' => 'Within 7 days', 'month' => '8–30 days', 'later' => '31+ days'];
    private const LEAVER_VIEWS = ['all' => 'All leavers', 'notice' => 'Notice period', 'exited' => 'Exited'];

    public function __construct(private BaseConnection $db)
    {
    }

    public function forOrganization(array $org, array $scope, string $page, array $query, int $actor = 0, ?array $allowedBranches = null): array
    {
        $branches = array_column((new OrganizationReadModel($this->db))->branches($scope), null, 'id');
        if ($allowedBranches !== null) {
            $branches = array_intersect_key($branches, array_flip($allowedBranches));
        }
        $population = (new EmployeeModel($this->db))->listForOrganization($scope, $allowedBranches);
        $history = new EmployeeHistoryModel($this->db);
        $exitDates = $history->currentExitDates($scope);
        $notices = $page === 'leavers' ? (new EmployeeOffboardingModel($this->db))->notices($scope) : [];
        $reviews = $page === 'probation-reviews' ? $history->currentProbationReviews($scope) : [];
        if (in_array($page, ['future-starters', 'probation-reviews'], true)) {
            array_push($population, ...(new EmployeeOnboardingModel($this->db))->pendingForOrganization($scope, $allowedBranches));
        }
        $numbers = (new EmployeeNumberModel($this->db))->forOrganization($scope);
        $employeeNumbers = array_column(array_filter($numbers, static fn (array $row): bool => $row['employee_id'] !== null), 'number', 'employee_id');
        $draftNumbers = array_column(array_filter($numbers, static fn (array $row): bool => $row['onboarding_id'] !== null), 'number', 'onboarding_id');
        $branchId = filter_var($query['branch'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $from = self::date($query['from'] ?? null);
        $to = self::date($query['to'] ?? null);
        $reviewView = null;
        $starterView = null;
        $leaverView = null;
        $requestedView = $query['view'] ?? '';
        if ($page === 'probation-reviews') {
            $reviewView = is_string($requestedView) && isset(self::PROBATION_VIEWS[$requestedView]) ? $requestedView : 'under';
        }
        if ($page === 'future-starters') {
            $starterView = is_string($requestedView) && isset(self::STARTER_VIEWS[$requestedView]) ? $requestedView : 'all';
        }
        if ($page === 'leavers') {
            $leaverView = is_string($requestedView) && isset(self::LEAVER_VIEWS[$requestedView]) ? $requestedView : 'all';
        }
        $confirmed = $reviewView === 'confirmed';
        $dateField = $reviewView !== null && ($query['date_field'] ?? '') === 'start' ? 'start' : '';
        $reviewStatuses = $reviewView === 'open'
            ? array_intersect_key(ProbationReview::FILTER_LABELS, array_flip(['under', 'scheduled', 'due', 'extended']))
            : [];
        $reviewFilters = RecordQuery::filters($query['q'] ?? null, $query['status'] ?? null, array_keys($reviewStatuses));
        $base = 'organization/' . $scope['company_id'] . '/employees';
        $path = $base . '/' . ($page === 'probation-reviews' ? 'probation' : $page);
        $now = Administration::now();
        $rows = [];
        $decisionEditors = [];
        $counts = ['under' => 0, 'today' => 0, 'overdue' => 0, 'confirmed' => 0];
        $starterCounts = array_fill_keys(array_keys(self::STARTER_VIEWS), 0);
        $leaverCounts = array_fill_keys(array_keys(self::LEAVER_VIEWS), 0);
        $filters = array_filter(['branch' => $branchId, 'from' => $from, 'to' => $to, 'date_field' => $dateField, 'q' => $reviewFilters['q']],
            static fn (int|string $value): bool => $value !== '' && $value !== 0);
        $returnFields = ['return_to' => 'probation-list', 'view' => $reviewView ?? '', 'status' => $reviewFilters['status']] + $filters;

        foreach ($population as $employee) {
            $currentBranch = (int) $employee['branch_id'];
            if ($branchId !== 0 && $currentBranch !== $branchId) {
                continue;
            }
            $draft = array_key_exists('invite_id', $employee);
            $number = ($draft ? $draftNumbers : $employeeNumbers)[$employee['id']] ?? '';
            if ($reviewFilters['q'] !== '' && mb_stripos($employee['name'] . ' ' . $number, $reviewFilters['q']) === false) {
                continue;
            }
            $exit = $draft ? null : ($exitDates[$employee['id']] ?? null);
            $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
            $branch = $branches[$currentBranch] ?? null;
            $today = new DateTimeImmutable('today', new DateTimeZone($branch['timezone'] ?? $org['timezone']));
            $start = self::date($profile['start_date'] ?? null);
            $status = $draft ? EmployeeDirectoryPresenter::onboardingStatus($employee, $now) : ($employee['active'] ? 'Active' : 'Inactive');
            $url = $base . '/' . $employee['id'] . '/employment';
            $actionLabel = 'Employment history';
            $statusTone = 'neutral';
            $probationDetails = [];
            $daysUntilStart = null;
            $leaverStatus = null;

            if ($page === 'future-starters') {
                if ($start === '' || $start < $today->format('Y-m-d')) {
                    continue;
                }
                $date = $start;
                $daysUntilStart = (int) $today->diff(new DateTimeImmutable($start, $today->getTimezone()))->days;
                $status = $exit === null ? $status : 'Exited';
                $statusTone = match ($status) {
                    'Active' => 'success', 'Ready to invite' => 'info', 'Invitation pending' => 'warning',
                    'Invitation expired', 'Exited' => 'danger', default => 'neutral',
                };
                if ($draft) {
                    $url = $base . '/onboarding/' . $employee['id'];
                    $actionLabel = 'Open record';
                }
            } elseif ($page === 'leavers') {
                $date = $exit ?? $notices[$employee['id']] ?? null;
                if ($date === null) {
                    continue;
                }
                $leaverStatus = $exit === null ? 'notice' : 'exited';
                $status = self::LEAVER_VIEWS[$leaverStatus];
                $statusTone = $exit === null ? 'warning' : 'danger';
                $url = $base . '/' . $employee['id'] . '/offboarding';
                $actionLabel = 'View offboarding';
            } else {
                $state = ProbationReview::state($profile, $draft ? null : ($reviews[$employee['id']] ?? null), $today);
                if ((! $draft && (! $employee['active'] || $exit !== null)) || $state['status'] === 'none') {
                    continue;
                }
                $daysRemaining = (int) $today->diff(new DateTimeImmutable($state['deadline'], $today->getTimezone()))->format('%r%a');
                $isConfirmed = $state['status'] === 'confirmed';
                $bucket = match (true) {
                    $isConfirmed => 'confirmed',
                    $daysRemaining < 0 => 'overdue',
                    $daysRemaining === 0 => 'today',
                    $state['status'] === 'under' => 'under',
                    default => null,
                };
                $date = $state['confirmedOn'] ?: $state['deadline'];
                $status = $state['label'];
                $statusTone = match (true) {
                    $bucket === 'overdue' => 'danger',
                    $isConfirmed => 'success',
                    in_array($state['status'], ['under', 'due'], true) => 'warning',
                    default => 'neutral',
                };
                $probationDetails = [
                    'probationStart' => $state['start'],
                    'reviewDue' => $state['deadline'],
                    'countdown' => $isConfirmed ? '' : $this->reviewCountdown($daysRemaining),
                ];
                $url = $draft ? $base . '/onboarding/' . $employee['id'] : $base . '/' . $employee['id'] . '/probation';
                $actionLabel = $draft ? 'Open record' : 'Open review';
            }

            $filterDate = $dateField === 'start' ? $probationDetails['probationStart'] : $date;
            if (($from !== '' && $filterDate < $from) || ($to !== '' && $filterDate > $to)) {
                continue;
            }
            if ($daysUntilStart !== null) {
                $starterBucket = match (true) {
                    $daysUntilStart <= 7 => 'week',
                    $daysUntilStart <= 30 => 'month',
                    default => 'later',
                };
                $starterCounts['all']++;
                $starterCounts[$starterBucket]++;
                if ($starterView !== 'all' && $starterView !== $starterBucket) {
                    continue;
                }
            }
            if ($leaverStatus !== null) {
                $leaverCounts['all']++;
                $leaverCounts[$leaverStatus]++;
                if ($leaverView !== 'all' && $leaverView !== $leaverStatus) {
                    continue;
                }
            }
            if ($reviewView !== null) {
                // Counts reflect the filters carried by the links before the selected view is applied.
                if ($bucket !== null) {
                    $counts[$bucket]++;
                }
                if (($reviewView === 'open' ? $isConfirmed : $reviewView !== $bucket)
                    || ($reviewFilters['status'] !== '' && $reviewFilters['status'] !== $state['status'])) {
                    continue;
                }
            }
            if ($reviewView !== null && ! $draft && $actor > 0 && $branch !== null && $branch['archived_at'] === null) {
                $editor = ProbationReviewPresenter::editor($employee, $state, $today, $actor, $url, $returnFields);
                if ($editor !== null) {
                    $decisionEditors[] = $editor;
                    $probationDetails['reviewActions'] = $editor['actions'];
                }
            }
            $rows[] = [
                'name' => $employee['name'],
                'number' => $number,
                'branch' => $branch['name'] ?? 'Unassigned',
                'date' => $date,
                'status' => $status,
                'url' => $url,
                'actionLabel' => $actionLabel,
                'onboarding' => $draft,
                'statusTone' => $statusTone,
                'daysUntilStart' => $daysUntilStart,
                'leaverStatus' => $leaverStatus,
            ] + $probationDetails;
        }

        $direction = $page === 'leavers' || $confirmed ? -1 : 1;
        usort($rows, static fn (array $a, array $b): int =>
            $direction * strcmp($a['date'], $b['date']) ?: strnatcasecmp($a['name'], $b['name']));
        $activeFilterCount = (int) ($branchId !== 0) + (int) ($from !== '') + (int) ($to !== '')
            + (int) ($reviewFilters['q'] !== '') + (int) ($reviewFilters['status'] !== '');
        $dateLabel = match ($page) {
            'future-starters' => 'Joining date',
            'leavers' => match ($leaverView) {
                'notice' => 'Last working day', 'exited' => 'Exit date', default => 'Last working day / exit date',
            },
            default => $confirmed ? 'Confirmed on' : 'Review due date',
        };

        [$tabLabels, $tabCounts, $currentView, $defaultView, $tabLabel] = match ($page) {
            'future-starters' => [self::STARTER_VIEWS, $starterCounts, $starterView, 'all', 'Future starter views'],
            'leavers' => [self::LEAVER_VIEWS, $leaverCounts, $leaverView, 'all', 'Leaver views'],
            default => [self::PROBATION_VIEWS, $counts, $reviewView, 'under', 'Probation review views'],
        };
        $tabs = [];
        $listUrl = site_url($path);
        foreach ($tabLabels as $view => $label) {
            $params = ($view === $defaultView ? [] : ['view' => $view]) + $filters;
            $tabs[] = ['label' => $label, 'current' => $view === $currentView, 'count' => $tabCounts[$view] ?? null,
                'url' => $listUrl . ($params === [] ? '' : '?' . http_build_query($params))];
        }
        $tabFilter = $currentView === $defaultView ? null : $currentView;
        $clearUrl = $listUrl . ($tabFilter === null ? '' : '?' . http_build_query(['view' => $tabFilter]));
        $collection = match (true) {
            $starterView !== null => $this->starterCollection($rows),
            $reviewView !== null => $this->probationCollection($rows, self::PROBATION_VIEWS[$reviewView], $confirmed),
            default => $this->leaverCollection($rows, $dateLabel),
        };

        $dateFilterLabel = $starterView !== null ? 'Joining date' : ($leaverView !== null ? $dateLabel : 'Date');
        return compact('path', 'branches', 'branchId', 'from', 'to', 'dateField', 'reviewView', 'reviewStatuses', 'reviewFilters', 'tabs',
            'tabLabel', 'tabFilter', 'clearUrl', 'rows', 'activeFilterCount', 'dateLabel', 'dateFilterLabel', 'collection', 'decisionEditors');
    }

    public static function probationReturnPath(int $companyId, array $input): string
    {
        // Rebuild the destination from known filters so a posted value cannot redirect elsewhere.
        $view = $input['view'] ?? '';
        $view = is_string($view) && isset(self::PROBATION_VIEWS[$view]) && $view !== 'under' ? $view : '';
        $statuses = $view === 'open' ? ['under', 'scheduled', 'due', 'extended'] : [];
        $filters = array_filter([
            'view' => $view, 'branch' => RecordQuery::positiveId($input['branch'] ?? null),
            'from' => self::date($input['from'] ?? null), 'to' => self::date($input['to'] ?? null),
            'date_field' => ($input['date_field'] ?? '') === 'start' ? 'start' : '',
        ] + RecordQuery::filters($input['q'] ?? null, $input['status'] ?? null, $statuses),
            static fn (mixed $value): bool => $value !== null && $value !== '');
        return "organization/$companyId/employees/probation" . ($filters === [] ? '' : '?' . http_build_query($filters));
    }

    private function reviewCountdown(int $daysRemaining): array|string
    {
        $days = abs($daysRemaining);
        $label = $days . ($days === 1 ? ' day' : ' days');

        return match (true) {
            $daysRemaining < 0 => ['badge' => $label . ' overdue', 'tone' => 'danger'],
            $daysRemaining === 0 => ['badge' => 'Due today', 'tone' => 'warning'],
            default => $label . ' remaining',
        };
    }

    private function starterCollection(array $rows): array
    {
        return [
            'key' => 'future-starters', 'heading' => 'Upcoming starters', 'nameColumn' => 'Employee',
            'columns' => ['Branch', 'Joining date', 'Starts in', 'Status'], 'responsiveRows' => true,
            'cardView' => 'App\Modules\Employees\Views\lifecycle_record_card',
            'meta' => RecordQuery::countLabel(count($rows), count($rows), 'employee', 'employees'),
            'empty' => 'No future starters match these filters.',
            'rows' => array_map(static function (array $row): array {
                $joining = ['date' => $row['date']];
                $days = $row['daysUntilStart'];
                $countdown = match ($days) {
                    0 => 'Starts today',
                    1 => 'Tomorrow',
                    default => $days . ' days',
                };
                if ($days <= 7) {
                    $countdown = ['badge' => $countdown, 'tone' => $days === 0 ? 'warning' : 'info'];
                }
                $status = ['badge' => $row['status'], 'tone' => $row['statusTone']];

                return [
                    'name' => $row['name'], 'subtitle' => $row['number'],
                    'cells' => [$row['branch'], $joining, $countdown, $status],
                    'card' => ['branch' => $row['branch'], 'status' => $status,
                        'dates' => ['Joining date' => $joining], 'timingLabel' => 'Starts in', 'timing' => $countdown,
                        'actionInFooter' => $row['onboarding']],
                    'actions' => [self::recordAction($row)],
                ];
            }, $rows),
        ];
    }

    private function probationCollection(array $rows, string $heading, bool $confirmed): array
    {
        return [
            'key' => 'probation-reviews', 'heading' => $heading, 'nameColumn' => 'Employee',
            'columns' => ['Branch', 'Probation start date', 'Review due date', 'Days remaining', 'Status', ...($confirmed ? ['Confirmed on'] : [])],
            'responsiveRows' => true, 'cardView' => 'App\Modules\Employees\Views\lifecycle_record_card',
            'meta' => RecordQuery::countLabel(count($rows), count($rows), 'employee', 'employees'),
            'empty' => 'No employees match this view.',
            'rows' => array_map(static function (array $row) use ($confirmed): array {
                $start = ['date' => $row['probationStart']];
                $due = ['date' => $row['reviewDue']];
                $status = ['badge' => $row['status'], 'tone' => $row['statusTone']];
                $confirmation = $confirmed ? ['date' => $row['date']] : null;
                return [
                    'name' => $row['name'], 'subtitle' => $row['number'],
                    'cells' => [$row['branch'], $start, $due, $row['countdown'], $status, ...($confirmation === null ? [] : [$confirmation])],
                    'card' => ['branch' => $row['branch'], 'status' => $status,
                        'dates' => ['Probation start date' => $start, 'Review due date' => $due],
                        'timingLabel' => $confirmation === null ? 'Days remaining' : 'Confirmed on',
                        'timing' => $confirmation ?? $row['countdown'], 'actionInFooter' => $row['onboarding']],
                    'actions' => [
                        ...($row['reviewActions'] ?? []),
                        self::recordAction($row),
                    ],
                ];
            }, $rows),
        ];
    }

    private function leaverCollection(array $rows, string $dateLabel): array
    {
        return [
            'key' => 'leavers', 'heading' => 'Notice periods and exits', 'nameColumn' => 'Employee',
            'columns' => ['Branch', $dateLabel, 'Status'], 'responsiveRows' => true,
            'cardView' => 'App\Modules\Employees\Views\lifecycle_record_card',
            'meta' => RecordQuery::countLabel(count($rows), count($rows), 'employee', 'employees'),
            'empty' => 'No leavers match these filters.',
            'rows' => array_map(static function (array $row): array {
                $date = ['date' => $row['date']];
                $label = $row['leaverStatus'] === 'notice' ? 'Last working day' : 'Exit date';
                $status = ['badge' => $row['status'], 'tone' => $row['statusTone']];
                return [
                    'name' => $row['name'], 'subtitle' => $row['number'], 'cells' => [$row['branch'], $date, $status],
                    'card' => ['branch' => $row['branch'], 'status' => $status, 'dates' => [$label => $date], 'actionInFooter' => true],
                    'actions' => [self::recordAction($row) + ['appearance' => 'text', 'icon' => 'arrow',
                        'ariaLabel' => 'View offboarding for ' . $row['name']]],
                ];
            }, $rows),
        ];
    }

    private static function recordAction(array $row): array
    {
        $action = ['label' => $row['actionLabel'], 'href' => site_url($row['url']), 'quiet' => true, 'compact' => true];
        if ($row['onboarding']) {
            $action['ariaLabel'] = $row['actionLabel'] . ' for ' . $row['name'];
            $action['icon'] = 'arrow';
            $action['appearance'] = 'text';
        }
        return $action;
    }

    private static function date(mixed $value): string
    {
        return is_string($value) && AttendanceDates::validDate($value) ? $value : '';
    }
}
