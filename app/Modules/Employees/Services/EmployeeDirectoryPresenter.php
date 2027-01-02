<?php

namespace App\Modules\Employees\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Access\Services\ModuleActionAccess;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Leave\Services\OpeningLeave;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Organizations\Services\ContractedHours;
use App\Modules\Organizations\Services\EmploymentTypes;
use App\Modules\Payroll\Services\EmployeePayrollProfiles;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Payroll\Services\PayrollApplicability;
use App\Modules\Payroll\Services\SalaryDeductionPresenter;
use DateTimeImmutable;
use DateTimeZone;

final class EmployeeDirectoryPresenter
{
    private const STATUSES = ['Active', 'Notice period', 'Inactive', 'Exited', 'Ready to invite', 'Invitation pending', 'Invitation expired', 'Invitation cancelled'];

    private function orderByCreation(array &$records, array $events, bool $oldestFirst): void
    {
        $created = [];
        foreach ($events as $event) {
            $key = $event['employee_id'] === null ? 'draft-' . $event['onboarding_id'] : 'employee-' . $event['employee_id'];
            $stamp = [$event['occurred_at'], (int) $event['id'], 0];
            // Activation also emits employee.created. Keep the original onboarding date.
            if (! isset($created[$key]) || $stamp < $created[$key]) {
                $created[$key] = $stamp;
            }
        }
        $order = static function (array $row) use ($created): array {
            $draft = array_key_exists('invite_id', $row);
            $key = ($draft ? 'draft-' : 'employee-') . $row['id'];
            return $created[$key] ?? ['', (int) $row['id'], (int) $draft];
        };
        usort($records, static function (array $a, array $b) use ($order, $oldestFirst): int {
            $left = $order($a);
            $right = $order($b);
            // Keep records without creation history below dated records in either direction.
            return (($left[0] === '') <=> ($right[0] === '')) ?: ($oldestFirst ? $left <=> $right : $right <=> $left);
        });
    }

    /** Prepare directory display data after the controller has resolved access and fetched records. */
    public function prepare(array $data, string $action, array $query = [], ?array $record = null): array
    {
        [
            'employees' => $employees,
            'onboarding' => $onboarding,
            'grants' => $grants,
            'branches' => $branches,
            'catalog' => $catalog,
            'permissions' => $permissions,
            'org' => $org,
        ] = $data;
        $catalog = array_map(static fn (array $item): array => $item + [
            'assignable' => $item['kind'] !== 'shift' || AttendanceDates::sameDayShift($item['details'] ?? ''),
        ], $catalog);

        $canManageEmployees = in_array('employees', $permissions, true);
        $canCreateEmployee = AdminAccess::canCreateEmployees($permissions);
        $canUpdateEmployee = AdminAccess::canUpdateEmployees($permissions);
        $canManagePayroll = $canManageEmployees && in_array('payroll_inputs', $permissions, true);

        $available = [];
        $assigned = array_map('intval', array_column($employees, 'user_id'));
        foreach ($grants as $grant) {
            if (! $grant['revoked_at'] && ! in_array((int) $grant['user_id'], $assigned, true)) {
                $available[$grant['user_id']] = $grant['email'] ?? 'User #' . $grant['user_id'];
            }
        }
        if (! $canManageEmployees) {
            $available = [];
        }

        $targetId = $record !== null && ! $record['isDraft'] ? (int) $record['id'] : null;
        $managerOptions = (new ReportingLine($employees))->managerOptions($targetId);
        $employeeNames = array_column($employees, 'name', 'id');
        $templates = [];
        if ($canManageEmployees && $canCreateEmployee && $record === null) {
            foreach ($employees as $source) {
                if ($source['active']) {
                    $templates[] = ['label' => $source['name'], 'fields' => json_encode(array_intersect_key($source,
                        array_flip(['branch_id', 'department_id', 'designation_id'])), JSON_THROW_ON_ERROR)];
                }
            }
        }
        $draftBranches = array_filter($branches, static fn ($branch) => $branch['archived_at'] === null);
        $formData = compact('action', 'branches', 'catalog', 'available', 'managerOptions');
        $formData += compact('templates', 'draftBranches');
        if ($canManagePayroll && isset($data['startingPeriod'])) {
            $stored = json_decode($data['startingSalary']['starting_profile'] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $values = $stored['applicability'] ?? [];
            $defaults = PayrollApplicability::values($data['startingDefaults'] ?? null);
            $formData['startingSetup'] = [
                'fields' => EmployeePayrollProfiles::COMPONENTS + ['annual_ctc' => 'Annual CTC (optional)'],
                'amounts' => array_map(EmployeePayrollProfilePresenter::decimal(...), $stored['components'] ?? []),
                'coverage' => EmployeePayrollProfiles::APPLICABILITY,
                'inherited' => array_intersect_key($defaults, EmployeePayrollProfiles::APPLICABILITY),
                'values' => $values,
                'defaults' => array_map(static fn ($value) => match ($value) {
                    'yes' => 'Applies', 'no' => 'Does not apply', default => 'Review needed',
                }, array_intersect_key($defaults, EmployeePayrollProfiles::APPLICABILITY)),
                'rules' => SalaryDeductionPresenter::editor($values, (int) ($values['pt_branch'] ?? 0),
                    $defaults, display_month($data['startingPeriod'])),
            ];
            if (isset($stored['annual_ctc_minor'])) {
                $formData['startingSetup']['amounts']['annual_ctc'] = EmployeePayrollProfilePresenter::decimal($stored['annual_ctc_minor']);
            }
        }
        $formData['action'] = $record['path'] ?? $action;
        $formData += [
            'bloodGroups' => EmployeeOnboardingProfile::BLOOD_GROUPS,
            'canEnterSalary' => $canManagePayroll && in_array($org['currency'], ['INR', 'BDT'], true),
            'salaryCurrency' => $org['currency'],
            'employeeNumberPrefix' => $org['employee_number_prefix'],
            'defaultContractedHours' => ContractedHours::fromOrganization($org),
            'contractedHoursOptions' => ContractedHours::options($org),
            'employmentTypeOptions' => EmploymentTypes::options($org),
            'currentManagerLabel' => null,
            'canClearManager' => true,
            'openingLeaveFields' => $record === null ? OpeningLeave::fields($data['openingLeaveTypes'] ?? []) : [],
            'canEditOpeningLeave' => OpeningLeave::canManage($permissions),
        ];
        $branchNames = array_column($branches, 'name', 'id');
        $branchZones = array_column($branches, 'timezone', 'id');
        $activeBranchIds = array_map('intval', array_column(array_filter($branches, static fn (array $branch): bool => $branch['archived_at'] === null), 'id'));
        $masters = array_column($catalog, null, 'id');
        $accountEmails = array_column($grants, 'email', 'user_id');
        $now = Administration::now();
        $canInvite = AdminAccess::canInviteEmployees($permissions);
        $actionPermissions = [
            'canCreateEmployee' => $canCreateEmployee,
            'canUpdateEmployee' => $canUpdateEmployee,
            'canManageEmployees' => $canManageEmployees,
            'canInvite' => $canInvite,
            'canManageDocuments' => ModuleActionAccess::allows($permissions, 'documents', 'view', $canManageEmployees),
            'canManageLetters' => $canManageEmployees && in_array('employee_documents', $permissions, true),
            'canManageBank' => $canManagePayroll,
            'canManageIdentity' => in_array('employee_identity', $permissions, true),
            'canManageTraining' => in_array('training', $permissions, true),
            'canViewPerformance' => ModuleActionAccess::allows($permissions, 'performance', 'view', false),
        ];
        $records = array_merge($employees, $onboarding);
        $departmentLabels = [0 => 'Unassigned'];
        $designationLabels = [0 => 'Unassigned'];
        foreach ($catalog as $item) {
            if ($item['kind'] === 'department') {
                $departmentLabels[(int) $item['id']] = $item['name'];
            }
            if ($item['kind'] === 'designation') {
                $designationLabels[(int) $item['id']] = $item['name'];
            }
        }
        $employeeNumbers = [];
        $draftNumbers = [];
        foreach ($data['numbers'] as $number) {
            if ($number['employee_id'] !== null) {
                $employeeNumbers[(int) $number['employee_id']] = $number['number'];
            } else {
                $draftNumbers[(int) $number['onboarding_id']] = $number['number'];
            }
        }
        $filterOptions = [
            'order_by' => [
                'created_asc' => 'Created at · Oldest first',
                'employee_number_asc' => 'Employee number · Ascending',
                'employee_number_desc' => 'Employee number · Descending',
                'name_asc' => 'Name · A to Z',
                'name_desc' => 'Name · Z to A',
            ],
            'branch' => $branchNames,
            'department' => $departmentLabels,
            'designation' => $designationLabels,
            'status' => array_combine(self::STATUSES, self::STATUSES),
            'probation' => ProbationReview::FILTER_LABELS,
        ];
        $filters = [];
        foreach (['q' => 120, 'employee_number' => 40] as $key => $limit) {
            $filters[$key] = is_string($query[$key] ?? null) ? mb_substr(trim($query[$key]), 0, $limit) : '';
        }
        foreach ($filterOptions as $key => $options) {
            $value = $query[$key] ?? '';
            $filters[$key] = is_string($value) && isset($options[$value]) ? $value : '';
        }
        $sort = $filters['order_by'];
        if ($record === null) {
            $this->orderByCreation($records, $data['creationEvents'] ?? [], $sort === 'created_asc');
        }
        $appliedFilters = array_filter($filters, static fn (string $value): bool => $value !== '');
        $transferScope = array_key_exists('transferScope', $data) ? $data['transferScope'] : [];
        $destinations = array_intersect_key($branchNames, array_flip($activeBranchIds));
        if ($transferScope !== null) {
            $destinations = array_intersect_key($destinations, array_flip($transferScope));
        }
        $transferEditor = null;
        $activeFilterCount = count($appliedFilters);
        $searchFilters = array_diff_key($appliedFilters, ['q' => '']);
        $filterChips = [];
        foreach ($appliedFilters as $key => $value) {
            $label = match ($key) {
                'q' => 'Search',
                'order_by' => 'Order by',
                'employee_number' => 'Employee number',
                default => ucfirst($key),
            };
            $remaining = array_diff_key($appliedFilters, [$key => $value]);
            $filterChips[] = [
                'label' => $label,
                'value' => $filterOptions[$key][$value] ?? $value,
                'url' => site_url($action) . ($remaining === [] ? '' : '?' . http_build_query($remaining)),
            ];
        }

        $directory = [];
        $statusCounts = [];
        $profilePresenter = new EmployeeProfilePresenter();
        $actionPresenter = new EmployeeActionsPresenter();
        $base = 'organization/' . $org['id'];
        foreach ($records as $employee) {
            $isDraft = array_key_exists('invite_id', $employee);
            if ($record !== null && ($record['id'] !== (int) $employee['id'] || $record['isDraft'] !== $isDraft)) {
                continue;
            }
            $exitDate = $isDraft ? null : ($data['exitDates'][$employee['id']] ?? null);
            $noticeDate = $isDraft ? null : ($data['noticeDates'][$employee['id']] ?? null);
            $unlinked = ! $isDraft && ! isset($employee['user_id']);
            if ($unlinked) {
                $employee['invite_id'] = $employee['login_invite_id'] ?? null;
            }
            $status = match (true) {
                $isDraft => self::onboardingStatus($employee, $now),
                $exitDate !== null => 'Exited',
                $unlinked && $employee['active'] => self::onboardingStatus($employee, $now),
                $noticeDate !== null => 'Notice period',
                (bool) $employee['active'] => 'Active',
                default => 'Inactive',
            };
            $statusTone = match ($status) {
                'Active' => 'success',
                'Ready to invite' => 'info',
                'Invitation pending', 'Notice period' => 'warning',
                'Invitation expired', 'Exited' => 'danger',
                default => 'neutral',
            };
            $pending = $status === 'Invitation pending';
            $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
            if (! $isDraft) {
                $employee['email'] = $employee['unlinked_email'] ?? $accountEmails[$employee['user_id']] ?? '';
                $legacy = $profile['work_email'] ?? '';
                $employee['emailVersion'] = hash('sha256', $employee['email'] . "\0" . $legacy);
                $employee['canChangeLogin'] = $canInvite && $employee['active'] && $employee['email'] !== '';
                $employee['previousContact'] = strcasecmp($legacy, $employee['email']) !== 0 ? $legacy : '';
            }
            $employee['employee_number'] = ($isDraft ? $draftNumbers : $employeeNumbers)[$employee['id']] ?? '';
            $branchId = (int) $employee['branch_id'];
            $departmentId = (int) ($employee['department_id'] ?? 0);
            $designationId = (int) ($employee['designation_id'] ?? 0);
            $branchName = $branchNames[$branchId] ?? 'Unassigned';
            $department = $departmentLabels[$departmentId] ?? 'Unassigned';
            $designation = $designationLabels[$designationId] ?? 'Unassigned';
            $manager = $employeeNames[$employee['manager_id'] ?? 0] ?? '';
            $employmentType = $profile['employment_type'] ?? '';
            $startDate = $profile['start_date'] ?? '';
            $search = implode(' ', [$employee['name'], $employee['employee_number'], $employee['email'], $branchName, $department, $designation, $manager]);
            if (($filters['q'] !== '' && mb_stripos($search, $filters['q']) === false)
                || ($filters['employee_number'] !== '' && stripos($employee['employee_number'], $filters['employee_number']) === false)
                || ($filters['branch'] !== '' && $branchId !== (int) $filters['branch'])
                || ($filters['department'] !== '' && $departmentId !== (int) $filters['department'])
                || ($filters['designation'] !== '' && $designationId !== (int) $filters['designation'])) {
                continue;
            }
            $branchZone = $branchZones[$employee['branch_id']] ?? $org['timezone'];
            $branchDate = new DateTimeImmutable('today', new DateTimeZone($branchZone));
            $review = $isDraft ? null : ($data['probationReviews'][$employee['id']] ?? null);
            $probation = ProbationReview::state($profile, $review, $branchDate);
            if ($filters['probation'] !== '' && $filters['probation'] !== $probation['status']) {
                continue;
            }
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
            if ($filters['status'] !== '' && $status !== $filters['status']) {
                continue;
            }
            $today = $branchDate->format('Y-m-d');
            $serviceLength = $this->serviceLength($startDate, $today, $exitDate);
            $probationStatus = $probation['label'];
            $hasProbation = $probation['start'] !== '';
            $probationTermsLocked = $review !== null;
            $probationStart = $probationStatus === 'Probation scheduled'
                ? DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $branchDate->getTimezone())
                : false;
            $probationStartLabel = $probationStart ? $probationStart->format('d-m-Y') : '';
            $probationReviewDate = $review === null ? '' : ($probation['confirmedOn'] ?: $probation['deadline']);
            $detailPath = $action . '/' . ($isDraft ? 'onboarding/' : '') . $employee['id'];
            $recordKey = ($isDraft ? 'draft-' : 'employee-') . $employee['id'];
            $profileDialogId = $recordKey . '-profile';
            $editDialogId = $recordKey . '-edit';
            $hasSchedule = $canManageEmployees && ($isDraft || (bool) $employee['active']);
            $canQuickEdit = $canManageEmployees && ! $isDraft && $employee['active'] && $data['actorId'] !== (int) $employee['user_id'];
            $canManageLocation = ($isDraft || ($employee['active'] && $data['actorId'] !== (int) $employee['user_id']))
                && in_array($branchId, $activeBranchIds, true) && array_key_exists('locationBranchIds', $data)
                && ($data['locationBranchIds'] === null || in_array($branchId, $data['locationBranchIds'], true));

            $row = compact(
                'employee',
                'isDraft',
                'status',
                'statusTone',
                'noticeDate',
                'pending',
                'branchName',
                'department',
                'designation',
                'manager',
                'employmentType',
                'startDate',
                'serviceLength',
                'probationStatus',
                'probationStartLabel',
                'probationReviewDate',
                'hasProbation',
                'probationTermsLocked',
                'detailPath',
                'recordKey',
                'profileDialogId',
                'editDialogId',
                'hasSchedule',
                'canQuickEdit',
                'canManageLocation',
            );
            if ($record !== null) {
                if ($isDraft) {
                    $formData['openingLeaveFields'] = OpeningLeave::fields($data['openingLeaveTypes'] ?? [],
                        OpeningLeave::decode($employee['opening_leave_snapshot'] ?? null));
                }
                $managerId = $employee['manager_id'];
                $formData['currentManagerLabel'] = $managerId === null ? 'Unassigned' : ($employeeNames[$managerId] ?? 'Manager unavailable');
                $formData['canClearManager'] = $managerId !== null;
                unset($formData['managerOptions'][$managerId]);
                $versions = $data['versions'];
                $row['schedulePanel'] = $hasSchedule ? $this->schedulePanel($record['path'], $employee, $catalog, $versions, $isDraft) : [];
                if (! $isDraft && $hasSchedule) {
                    $last = $versions[0]['effective_date'] ?? '';
                    $selected = $row['schedulePanel']['fields']['weekly_off']['selected'];
                    $minimum = $last >= $today
                        ? (new DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d') : $today;
                    if (isset($data['lastLockedMonth'])) {
                        $firstOpen = (new DateTimeImmutable($data['lastLockedMonth']))->modify('first day of next month');
                        $minimum = max($minimum, $firstOpen->format('Y-m-d'));
                    }
                    $formData['weeklyOffEdit'] = [
                        'selected' => (int) $selected,
                        'version' => $last . ':' . (int) $selected,
                        'minimum' => $minimum,
                        'scheduled' => $last > $today ? display_date($last) : '',
                    ];
                }
                $row['startingSalary'] = [];
                if (isset($data['startingSalary'])) {
                    $minor = (int) $data['startingSalary']['monthly_minor'];
                    $row['startingSalary'] = [
                        'amount' => sprintf('%d.%02d', intdiv($minor, 100), $minor % 100),
                        'month' => substr($data['startingSalary']['effective_month'], 0, 7),
                    ];
                }
                $row['deductionPanel'] = $canManagePayroll && ! $isDraft
                    ? (new EmployeeDeductionPresenter($org['currency'], $org['timezone']))->prepare(
                        $employee, $data['salaryDetails'], $data['deductionPlans'], $record['path'],
                    )
                    : null;
                $row['profileDetails'] = $profilePresenter->prepare(
                    $row, $profile, $probation, $versions, $masters, $today, $exitDate,
                    $canManagePayroll ? $org['currency'] : null,
                    compact('branchZone') + array_intersect_key($data, array_flip([
                        'workBranches', 'pendingProfileRequests', 'documentExpiryDates', 'payrollProfiles',
                    ])),
                );
            } else {
                $ownerType = $isDraft ? 'onboarding' : 'employee';
                $row['hasPhoto'] = isset($data['photoOwners'][$ownerType][$employee['id']]);
                $row['photoUrl'] = $row['hasPhoto'] ? site_url($detailPath . '/photo/image') : base_url(EmployeePhoto::DEFAULT_IMAGE);
                $row['shortcuts'] = $actionPresenter->shortcuts($row, $actionPermissions, $base);
                if ($canQuickEdit && isset($destinations[$branchId]) && count($destinations) > 1) {
                    $id = (int) $employee['id'];
                    $selected = ($query['transfer'] ?? '') === (string) $id;
                    $row['transferLink'] = [
                        'href' => ($selected ? '' : site_url($action) . '?' . http_build_query($appliedFilters + ['transfer' => $id])) . '#home-branch',
                        'id' => $id, 'source' => $branchId, 'name' => $employee['name'], 'branch' => $branchName,
                    ];
                    if ($selected || $transferEditor === null) {
                        $transferEditor = [
                            'selected' => $selected ? $row['transferLink'] : null,
                            'options' => $destinations, 'path' => "$action/bulk/preview",
                            'hidden' => ['operation' => 'branch', 'directory' => '1', 'return_filters' => $appliedFilters],
                        ];
                    }
                }
            }
            $directory[] = $row;
        }
        if ($sort !== '' && $sort !== 'created_asc') {
            $field = str_starts_with($sort, 'name_') ? 'name' : 'employee_number';
            $direction = str_ends_with($sort, '_desc') ? -1 : 1;
            // Stable sorting retains newest-first ties, including unnumbered drafts.
            usort($directory, static function (array $a, array $b) use ($field, $direction): int {
                $left = trim((string) $a['employee'][$field]);
                $right = trim((string) $b['employee'][$field]);
                return (($left === '') <=> ($right === '')) ?: $direction * strnatcasecmp($left, $right);
            });
        }

        return compact(
            'formData',
            'directory',
            'filters',
            'filterOptions',
            'searchFilters',
            'filterChips',
        ) + $actionPermissions + [
            'directoryTotal' => count($records),
            'transferEditor' => $transferEditor,
            'statusLinks' => $record === null ? $this->statusLinks($action, $appliedFilters, $statusCounts) : [],
            'activeFilterCount' => $activeFilterCount,
            'hasFilters' => $activeFilterCount > 0,
            'hasActiveBranches' => in_array(null, array_column($branches, 'archived_at'), true),
        ];
    }

    private function statusLinks(string $action, array $filters, array $counts): array
    {
        $current = $filters['status'] ?? '';
        unset($filters['status']);
        $url = site_url($action);
        $links = [[
            'label' => 'All employees', 'count' => array_sum($counts), 'active' => $current === '', 'tone' => 'all',
            'url' => $filters === [] ? $url : $url . '?' . http_build_query($filters),
        ]];
        foreach (self::STATUSES as $status) {
            $count = $counts[$status] ?? 0;
            if ($count > 0 || $status === $current) {
                $links[] = [
                    'label' => $status, 'count' => $count, 'active' => $status === $current,
                    'tone' => match ($status) {
                        'Active' => 'success',
                        'Ready to invite' => 'info',
                        'Invitation pending', 'Notice period' => 'warning',
                        'Exited', 'Invitation expired' => 'danger',
                        default => 'neutral',
                    },
                    'url' => $url . '?' . http_build_query($filters + ['status' => $status]),
                ];
            }
        }
        return count($links) > 1 ? $links : [];
    }

    public static function onboardingStatus(array $employee, string $now): string
    {
        return match (true) {
            $employee['invite_id'] === null => 'Ready to invite',
            ! empty($employee['revoked_at']) => 'Invitation cancelled',
            ($employee['expires_at'] ?? '') > $now => 'Invitation pending',
            default => 'Invitation expired',
        };
    }

    private function serviceLength(string $startDate, string $today, ?string $exitDate): string
    {
        // These are business dates. Count calendar days without applying daylight-saving offsets.
        $zone = new DateTimeZone('UTC');
        $joined = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $zone);
        if ($joined === false || $joined->format('Y-m-d') !== $startDate) {
            return '—';
        }
        if ($startDate > $today) {
            return 'Not started';
        }
        $endDate = $exitDate === null ? $today : min($exitDate, $today);
        if ($endDate < $startDate) {
            return '—';
        }

        $end = new DateTimeImmutable($endDate, $zone);
        $years = $joined->diff($end)->y;
        $anniversary = $joined->modify("+$years years");
        $days = $anniversary->diff($end)->days;
        $dayLabel = $days === 1 ? '1 day' : "$days days";
        if ($years === 0) {
            return $dayLabel;
        }

        $yearLabel = $years === 1 ? '1 year' : "$years years";
        return "$yearLabel, $dayLabel";
    }

    private function schedulePanel(string $action, array $employee, array $catalog, array $versions, bool $isDraft): array
    {
        foreach ($versions as &$version) {
            $version['assignments'] = json_decode($version['assignments'], true, flags: JSON_THROW_ON_ERROR);
        }
        unset($version);
        $latest = $versions[0]['assignments'] ?? null;
        $fields = [];
        foreach (EmployeeOnboardingProfile::ASSIGNMENTS as $kind => $label) {
            $options = array_filter($catalog, static fn (array $item): bool => $item['kind'] === $kind && $item['assignable']);
            $fields[$kind] = [
                'label' => $label,
                'options' => array_column($options, 'name', 'id'),
                'selected' => $latest === null ? $employee[$kind . '_id'] : ($latest[$kind]['id'] ?? null),
            ];
        }
        return [
            'action' => $action,
            'formFields' => ['action' => $isDraft ? 'schedule-draft' : 'schedule', 'id' => (string) $employee['id']],
            'fields' => $fields,
            'versions' => $versions,
            'isDraft' => $isDraft,
        ];
    }
}
