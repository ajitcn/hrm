<?php

namespace App\Modules\Employees\Services;

use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use DateTimeImmutable;
use DateTimeZone;

final class EmployeeProfilePresenter
{
    private const SECTION_ICONS = [
        'Employment' => 'building',
        'Personal & contact' => 'profile',
        'Emergency contact' => 'people',
        'Probation' => 'calendar',
        'Attendance & leave' => 'clock',
        'Additional work branches' => 'building',
        'Account setup' => 'key',
        'Document status' => 'file',
        'Compensation' => 'deduction',
        'Current salary structure' => 'deduction',
    ];

    private const TABS = [
        'employment' => ['label' => 'Employment', 'icon' => 'building', 'sections' => ['Employment', 'Probation']],
        'personal' => ['label' => 'Personal', 'icon' => 'profile', 'sections' => ['Personal & contact', 'Emergency contact']],
        'attendance' => ['label' => 'Attendance & Leave', 'icon' => 'clock', 'sections' => ['Attendance & leave', 'Additional work branches']],
        'onboarding' => ['label' => 'Onboarding', 'icon' => 'key', 'sections' => ['Account setup']],
        'documents' => ['label' => 'Documents', 'icon' => 'file', 'sections' => ['Document status']],
        'payroll' => ['label' => 'Payroll', 'icon' => 'deduction', 'sections' => ['Compensation', 'Current salary structure']],
    ];

    public function prepare(
        array $row,
        array $profile,
        array $probation,
        array $versions,
        array $masters,
        string $today,
        ?string $exitDate,
        ?string $payrollCurrency,
        array $context,
    ): array {
        $employee = $row['employee'];
        $summary = [
            ['label' => 'Home branch', 'icon' => 'building', 'value' => $row['branchName']],
            ['label' => 'Reporting manager', 'icon' => 'people', 'value' => $row['manager'] ?: 'Unassigned'],
            ['label' => 'Joining date', 'icon' => 'calendar', 'value' => $this->date($row['startDate']) ?: 'Not recorded'],
            ['label' => 'Length of service', 'icon' => 'clock', 'value' => $row['serviceLength'] === '—' ? 'Joining date needed' : $row['serviceLength']],
        ];
        $sections = [
            'Employment' => [
                'Department' => $row['department'],
                'Designation' => $row['designation'],
                'Employment type' => $row['employmentType'],
                'Contracted hours per week' => $profile['contracted_hours'] ?? '',
                'Home branch time zone' => $context['branchZone'],
            ],
            'Personal & contact' => [
                'Work email' => $employee['email'],
                'Telephone' => $profile['phone'] ?? '',
                'Gender' => $profile['gender'] ?? '',
                'Date of birth' => $this->date($profile['birth_date'] ?? ''),
                'Blood group' => $profile['blood_group'] ?? '',
            ],
        ];
        if ($row['noticeDate'] !== null) {
            $sections['Employment']['Last working day'] = $this->date($row['noticeDate']);
        }
        if ($exitDate !== null) {
            $sections['Employment']['Exit date'] = $this->date($exitDate);
        }
        $address = [];
        foreach (['address_1', 'address_2', 'city', 'region', 'postcode', 'country'] as $key) {
            $address[] = $profile[$key] ?? '';
        }
        $sections['Personal & contact']['Current address'] = implode(', ', array_filter($address, 'strlen'));
        $sections['Emergency contact'] = [
            'Name' => $profile['emergency_name'] ?? '',
            'Relationship' => $profile['emergency_relationship'] ?? '',
            'Phone' => $profile['emergency_phone'] ?? '',
        ];
        if ($probation['start'] !== '') {
            $length = $profile['probation_length'] ?? '';
            $unit = $profile['probation_unit'] ?? '';
            $sections['Probation'] = [
                'Status' => $probation['label'],
                'Original duration' => $length === '' ? '' : $length . ' ' . ((int) $length === 1 ? rtrim($unit, 's') : $unit),
                ($probation['start'] > $today ? 'Starts on' : 'Started on') => $this->date($probation['start']),
            ];
            if ($probation['confirmedOn'] !== '') {
                $sections['Probation']['Confirmed on'] = $this->date($probation['confirmedOn']);
            } else {
                $sections['Probation']['Review date'] = $this->date($probation['deadline']);
            }
        }
        $sections['Attendance & leave'] = $this->workSetup($employee, $versions, $masters, $today) + [
            'Attendance notes' => $profile['attendance_notes'] ?? '',
            'Leave notes' => $profile['leave_notes'] ?? '',
        ];
        $sections['Additional work branches'] = $this->workBranches($context['workBranches'], $today);
        $sections['Account setup'] = $this->accountSetup($row, $context);
        if (isset($context['documentExpiryDates'])) {
            $branchDate = new DateTimeImmutable($today, new DateTimeZone($context['branchZone']));
            $sections['Document status'] = $this->documentStatus($context['documentExpiryDates'], $branchDate);
        }
        if ($payrollCurrency !== null) {
            $month = substr($today, 0, 7);
            $sections['Compensation'] = $this->salary($row, $payrollCurrency, $month);
            if (! $row['isDraft']) {
                $drafts = array_filter($row['deductionPanel']['plans'] ?? [], static fn (array $plan): bool => $plan['status'] === 'Draft');
                $sections['Compensation']['Deduction drafts'] = (string) count($drafts);
                $structure = $this->currentSalaryStructure($row['deductionPanel']['salaries'], $context['payrollProfiles'], $month);
                if ($structure !== []) {
                    $sections['Current salary structure'] = $structure;
                }
            }
        }

        $tasks = [];
        foreach (EmployeeOnboardingProfile::tasks($profile['tasks'] ?? '') as $task) {
            $tasks[] = ['label' => $task, 'complete' => in_array($task, $profile['completed_tasks'] ?? [], true)];
        }
        $taskCount = count($tasks);
        $completedTaskCount = count(array_filter($tasks, static fn (array $task): bool => $task['complete']));
        $tabs = [];
        foreach (self::TABS as $key => $tab) {
            $tabSections = array_intersect_key($sections, array_flip($tab['sections']));
            if ($tabSections === []) {
                continue;
            }
            $tabs[$key] = [
                'label' => $tab['label'],
                'icon' => $tab['icon'],
                'sections' => $tabSections,
            ];
        }
        $sectionIcons = self::SECTION_ICONS;

        return compact('summary', 'tabs', 'sectionIcons', 'tasks', 'taskCount', 'completedTaskCount');
    }

    private function currentSalaryStructure(array $salaries, array $profiles, string $month): array
    {
        $bySalary = array_column($profiles, null, 'salary_id');
        foreach ($salaries as $salary) {
            if ($salary['month'] > $month) {
                continue;
            }
            $profile = $bySalary[$salary['id']] ?? null;
            return $profile === null ? [] : (new EmployeePayrollProfilePresenter())->fields($profile);
        }
        return [];
    }

    private function workBranches(array $assignments, string $today): array
    {
        $current = $upcoming = [];
        foreach ($assignments as $branch) {
            if ($branch['ends_on'] !== null && $branch['ends_on'] < $today) {
                continue;
            }
            $end = $branch['ends_on'] === null ? 'Ongoing' : 'Through ' . $this->date($branch['ends_on']);
            $label = $branch['branch_name'] . ' · ' . $this->date($branch['starts_on']) . ' · ' . $end;
            if ($branch['starts_on'] > $today) {
                $upcoming[] = $label;
            } else {
                $current[] = $label;
            }
        }
        return [
            'Current assignments' => $current === [] ? 'None' : implode("\n", $current),
            'Upcoming assignments' => $upcoming === [] ? 'None' : implode("\n", $upcoming),
        ];
    }

    private function accountSetup(array $row, array $context): array
    {
        if (! $row['isDraft'] && isset($row['employee']['user_id'])) {
            return [
                'Work account' => 'Linked',
                'Pending profile changes' => (string) $context['pendingProfileRequests'],
            ];
        }
        $setup = ['Invitation status' => $row['status']];
        if (! $row['isDraft']) {
            $setup['Work account'] = 'Not linked';
            $setup['Employee record'] = $row['employee']['active'] ? 'Active' : 'Inactive';
        }
        if ($row['pending'] && ! empty($row['employee']['expires_at'])) {
            $expires = new DateTimeImmutable($row['employee']['expires_at'], new DateTimeZone('UTC'));
            $setup['Invitation expires'] = $expires->setTimezone(new DateTimeZone($context['branchZone']))->format('d-m-Y, H:i T');
        }
        return $setup;
    }

    private function documentStatus(array $dates, DateTimeImmutable $today): array
    {
        $expired = $due = 0;
        $nearest = null;
        foreach ($dates as $date) {
            $status = EmployeeDocuments::expiryStatus($date, $today);
            if ($status === 'Expired') {
                $expired++;
                continue;
            }
            if ($status === 'Due within 30 days') {
                $due++;
            }
            if ($date !== null && ($nearest === null || $date < $nearest)) {
                $nearest = $date;
            }
        }
        return [
            'Uploaded documents' => (string) count($dates),
            'Expired' => (string) $expired,
            'Due within 30 days' => (string) $due,
            'Next expiry' => $nearest === null ? 'None' : $this->date($nearest),
        ];
    }

    private function workSetup(array $employee, array $versions, array $masters, string $today): array
    {
        $current = null;
        $upcoming = null;
        // Versions arrive newest first. Only a version effective by the branch date can replace the baseline.
        foreach ($versions as $version) {
            if ($version['effective_date'] <= $today) {
                $current = $version;
                break;
            }
            $upcoming = $version;
        }
        $snapshot = $current === null ? [] : json_decode($current['assignments'], true, flags: JSON_THROW_ON_ERROR);
        $fields = [];
        foreach (EmployeeOnboardingProfile::ASSIGNMENTS as $kind => $label) {
            $assignment = $current === null ? ($masters[$employee[$kind . '_id'] ?? 0] ?? null) : ($snapshot[$kind] ?? null);
            $fields[$label] = $assignment['name'] ?? 'Unassigned';
            if (in_array($kind, ['shift', 'weekly_off'], true) && ! empty($assignment['details'])) {
                $fields[$label] .= "\n" . $assignment['details'];
            }
        }
        if ($current !== null) {
            $fields['Effective from'] = $this->date($current['effective_date']);
        }
        if ($upcoming !== null) {
            $fields['Next scheduled change'] = $this->date($upcoming['effective_date']);
        }

        return $fields;
    }

    private function salary(array $row, string $currency, string $month): array
    {
        if ($row['isDraft']) {
            $salary = $row['startingSalary'];
            return $salary === [] ? ['Starting monthly salary' => ''] : [
                'Starting monthly salary' => $currency . ' ' . $salary['amount'],
                'Effective month' => $this->date($salary['month'] . '-01', 'M Y'),
            ];
        }

        $fields = ['Current monthly salary' => ''];
        $upcoming = null;
        foreach ($row['deductionPanel']['salaries'] ?? [] as $salary) {
            if ($salary['month'] <= $month) {
                $fields = ['Current monthly salary' => $salary['amount'], 'Effective month' => $salary['label']];
                break;
            }
            $upcoming = $salary;
        }
        if ($upcoming !== null) {
            $fields['Next monthly salary'] = $upcoming['amount'] . ' · ' . $upcoming['label'];
        }

        return $fields;
    }

    private function date(string $value, string $format = 'd-m-Y'): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value ? $date->format($format) : '';
    }
}
