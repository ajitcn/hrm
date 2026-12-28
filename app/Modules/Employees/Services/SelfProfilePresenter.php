<?php

namespace App\Modules\Employees\Services;

use DateTimeZone;

final class SelfProfilePresenter
{
    private const EMPLOYMENT_EVENTS = [
        'assignment' => 'Assignment updated',
        'promotion' => 'Promotion recorded',
        'probation_confirmed' => 'Probation confirmed',
        'probation_extended' => 'Probation extended',
        'rehired' => 'Rehired',
    ];

    public function prepare(
        array $employee,
        string $photoUrl,
        array $documents,
        array $requests,
        array $events,
        array $assignments,
        string $employeeNumber,
        string $accountEmail,
    ): array {
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        $requestHistory = (new ProfileRequestPresenter())->prepare($requests, $employee, new DateTimeZone($employee['timezone']), false, null);

        $history = [];
        foreach ($events as $event) {
            if (isset(self::EMPLOYMENT_EVENTS[$event['kind']])) {
                $history[] = [
                    'label' => self::EMPLOYMENT_EVENTS[$event['kind']],
                    'date' => $event['effective_date'],
                    'dateLabel' => display_date($event['effective_date']),
                ];
            }
        }

        $address = $this->recordedValues($profile, ['address_1', 'address_2', 'city', 'region', 'postcode', 'country']);
        $hours = $profile['contracted_hours'] ?? '';
        $designation = $assignments['designation']['name'] ?? '';
        $pendingCount = $requestHistory['counts']['pending'];
        return [
            'name' => $employee['name'], 'company' => $employee['company_name'], 'photoUrl' => $photoUrl,
            'employeeNumber' => $employeeNumber, 'designation' => $designation,
            'summary' => [
                ['label' => 'Home branch', 'value' => $employee['branch_name'], 'icon' => 'pin'],
                ['label' => 'Joined', 'value' => display_date($profile['start_date'] ?? null), 'icon' => 'calendar'],
                ['label' => 'Weekly hours', 'value' => $hours, 'icon' => 'clock'],
            ],
            'sections' => [
                ['id' => 'my-employment', 'label' => 'Employment', 'icon' => 'building', 'tone' => 'employment'],
                ['id' => 'my-contact', 'label' => 'Contact details', 'icon' => 'profile', 'tone' => 'contact'],
                ['id' => 'my-documents', 'label' => 'Documents', 'icon' => 'file', 'tone' => 'documents'],
                ['id' => 'my-profile-requests', 'label' => 'Profile requests', 'icon' => 'audit', 'tone' => 'requests',
                    'pending' => $pendingCount],
            ],
            'employment' => [
                'Department' => $assignments['department']['name'] ?? '',
                'Reporting manager' => $employee['manager_name'] ?? '',
                'Employment type' => $profile['employment_type'] ?? '',
                ...($designation === '' ? ['Designation' => ''] : []),
            ],
            'schedule' => [
                'Shift' => $assignments['shift']['name'] ?? '',
                'Shift hours' => $assignments['shift']['details'] ?? '',
                'Weekly off' => ($assignments['weekly_off']['details'] ?? '') ?: ($assignments['weekly_off']['name'] ?? ''),
                'Home branch time zone' => $employee['timezone'],
            ],
            'contact' => [
                'Work email' => ($profile['work_email'] ?? '') ?: $accountEmail,
                'Phone' => $profile['phone'] ?? '',
                'Address' => implode(', ', $address),
            ],
            'personal' => [
                'Date of birth' => display_date($profile['birth_date'] ?? null),
                'Gender' => $profile['gender'] ?? '',
                'Blood group' => $profile['blood_group'] ?? '',
            ],
            'emergency' => [
                'Name' => $profile['emergency_name'] ?? '',
                'Relationship' => $profile['emergency_relationship'] ?? '',
                'Phone' => $profile['emergency_phone'] ?? '',
            ],
            'history' => $history,
            'formSections' => [
                'Contact and address' => array_diff_key(ProfileChanges::FIELDS, EmployeeOnboardingProfile::EMERGENCY_FIELDS),
                'Emergency contact' => EmployeeOnboardingProfile::EMERGENCY_FIELDS,
            ],
            'profile' => $profile,
            'requests' => array_map(static fn (array $request): array => [
                'anchor' => $request['anchor'], 'status' => ['badge' => $request['status']['label'], 'tone' => $request['status']['tone']],
                'fields' => implode(', ', array_column($request['fields'], 'label')),
                'submitted' => $request['submitted'], 'reviewed' => $request['reviewed'],
            ], $requestHistory['rows']),
            'pendingCount' => $pendingCount,
            'documents' => array_map(static fn (array $document): array => [
                'name' => $document['name'], 'href' => site_url('my-profile/documents/' . $document['id']),
                'expiry' => $document['expires_on'], 'expiryLabel' => display_date($document['expires_on']),
                'status' => ['badge' => $document['status'], 'tone' => match ($document['status']) {
                    'Current' => 'success',
                    'Due within 30 days' => 'warning',
                    'Expired' => 'danger',
                    default => 'neutral',
                }],
            ], $documents),
        ];
    }

    private function recordedValues(array $profile, array $keys): array
    {
        return array_filter(array_map(static fn (string $key): string => $profile[$key] ?? '', $keys),
            static fn (string $value): bool => $value !== '');
    }
}
