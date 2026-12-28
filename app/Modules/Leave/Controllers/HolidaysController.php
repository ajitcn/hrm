<?php

namespace App\Modules\Leave\Controllers;

use App\Modules\Access\Services\ModuleActionAccess;
use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\AttendanceRosterModel;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Leave\Models\CalendarEventModel;
use App\Modules\Leave\Models\LeaveHolidayModel;
use App\Modules\Leave\Services\CalendarEvents;
use App\Modules\Leave\Services\LeaveCalendarPresenter;
use App\Modules\Leave\Services\LeaveConfiguration;
use App\Modules\Leave\Services\LeavePresenter;
use App\Modules\Leave\Services\LeaveReviewAccess;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class HolidaysController extends LeaveController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->authorizeAction($companyId, 'holidays', 'view');
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $today = new DateTimeImmutable('today', new DateTimeZone($org['timezone']));
        $defaultYear = (int) $today->format('Y');
        $year = LeavePresenter::year($this->request->getGet('year'), $defaultYear);
        $month = LeaveCalendarPresenter::month($this->request->getGet('month'), (int) $today->format('n'));
        $branchNames = array_column((new AttendanceRosterModel($db))->branches($scope, $branches), 'name', 'id');
        $query = $this->request->getGet('scope');
        $selectedBranch = is_string($query) && ($query === '0' || isset($branchNames[$query])) ? $query : '';
        $search = RecordQuery::search($this->request->getGet('q'));
        $legacy = $branches === null && array_diff(['leave', 'leave_manage'], $permissions) === [];
        $canCreate = ModuleActionAccess::allows($permissions, 'holidays', 'create', $legacy);
        $canUpdate = ModuleActionAccess::allows($permissions, 'holidays', 'update', $legacy);
        $canArchive = ModuleActionAccess::allows($permissions, 'holidays', 'archive', $legacy);
        $holidays = (new LeaveHolidayModel($db))->calendar($scope, "$year-01-01", "$year-12-31", $branches);
        $events = (new CalendarEventModel($db))->calendar($scope, "$year-01-01", "$year-12-31", $branches);
        $path = "organization/$companyId/leave/holidays";
        $calendarAccess = new LeaveReviewAccess($db, $org, (int) auth()->id());
        $createBranches = $calendarAccess->calendarBranches('create');
        $canUseCompanyScope = $createBranches === null;
        $createBranchNames = $canUseCompanyScope ? $branchNames : array_intersect_key($branchNames, array_flip($createBranches));
        $calendar = (new LeaveCalendarPresenter())->prepare($holidays, $events, $branchNames, $path, $year, $month, $today, $selectedBranch, $search,
            $canUpdate, $canArchive, $calendarAccess->calendarBranches('update'), $calendarAccess->calendarBranches('archive'));
        return $this->leavePage($org, $permissions, 'org_holidays', $calendar + compact(
            'path', 'year', 'month', 'branchNames', 'canCreate', 'selectedBranch', 'search', 'canUseCompanyScope', 'createBranchNames',
        ) + [
            'activeFilterCount' => (int) ($year !== $defaultYear) + (int) ($selectedBranch !== '') + (int) ($search !== ''),
            'requestKey' => bin2hex(random_bytes(16)),
            'primaryRecordAction' => $canCreate ? ['label' => 'Add calendar entry', 'href' => '#holiday-form', 'icon' => 'plus', 'editor' => true] : null,
        ]);
    }

    public function save(int $companyId)
    {
        try {
            $operation = match ($this->input('action')) {
                '' => 'create', 'edit-event' => 'update', 'archive', 'archive-event' => 'archive',
                default => throw new DomainException('Choose a valid calendar entry action.'),
            };
            [$org, $scope] = $this->authorizeAction($companyId, 'holidays', 'view');
            if ((new LeaveReviewAccess(db_connect(), $org, (int) auth()->id()))->calendarBranches($operation) === []) {
                return $this->denied();
            }
        } catch (DomainException) {
            return $this->denied();
        }
        $today = new DateTimeImmutable('today', new DateTimeZone($org['timezone']));
        $year = LeavePresenter::year($this->request->getPost('year'), (int) $today->format('Y'));
        $date = $this->input('work_date');
        $matchesYear = AttendanceDates::validDate($date) && substr($date, 0, 4) === (string) $year;
        $month = $matchesYear ? (int) substr($date, 5, 2) : LeaveCalendarPresenter::month($this->request->getPost('month'), (int) $today->format('n'));
        $returnScope = $this->input('return_scope');
        $query = ['year' => $year, 'month' => $month] + array_filter([
            'scope' => filter_var($returnScope, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) !== false ? $returnScope : '',
            'q' => RecordQuery::search($this->request->getPost('return_q')),
        ], static fn (string $value): bool => $value !== '');
        $url = site_url("organization/$companyId/leave/holidays") . '?' . http_build_query($query);
        return $this->leaveChange($url, function () use ($org, $scope, $date, $matchesYear): string {
            $db = db_connect();
            $actor = (int) auth()->id();
            $action = $this->input('action');
            if ($action === 'archive') {
                (new LeaveConfiguration($db))->archiveHoliday($org, $scope, $actor, $this->number('holiday_id') ?? 0, $this->input('reason'));
                return 'Holiday archived.';
            }
            if ($action === 'archive-event') {
                (new CalendarEvents($db))->archive(
                    $org, $scope, $actor, $this->number('event_id') ?? 0, $this->number('revision') ?? 0, $this->input('reason'),
                );
                return 'Event archived.';
            }
            if (! $matchesYear) {
                throw new DomainException('Choose a date in the selected calendar year.');
            }
            $type = $this->input('entry_type');
            if ($action === 'edit-event' || ($action === '' && $type === 'event')) {
                $id = $action === 'edit-event' ? ($this->number('event_id') ?? 0) : null;
                (new CalendarEvents($db))->save(
                    $org, $scope, $actor, $this->number('branch') ?? 0, $date, $this->input('name'), $this->input('description'),
                    $id, $this->number('revision') ?? 0, $this->input('request_key'),
                );
                return 'Event saved.';
            }
            if ($action !== '' || ! in_array($type, ['', 'holiday'], true)) {
                throw new DomainException('Choose a valid calendar entry type.');
            }
            (new LeaveConfiguration($db))->createHoliday($org, $scope, $actor, $this->number('branch') ?? 0, $date, $this->input('name'));
            return 'Holiday saved.';
        });
    }
}
