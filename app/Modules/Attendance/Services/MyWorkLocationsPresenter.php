<?php

namespace App\Modules\Attendance\Services;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class MyWorkLocationsPresenter
{
    public const FILTER_STATUSES = ['Approved', 'Pending', 'Enabled', 'Scheduled', 'Expired', 'Off', 'Unavailable'];

    public function inventory(array $locations, array $pending, array $filters, string $path): array
    {
        $rows = [];
        foreach ($pending as $request) {
            $rows[] = [
                'name' => $request['label'],
                'subtitle' => $request['reference'] . ' · ' . $request['submitted']['label'],
                'status' => 'Pending',
                'cells' => [['badge' => 'Pending', 'tone' => 'warning'], 'Requested · ' . $request['period'], null],
                'actions' => [[
                    'label' => 'View request', 'href' => $request['href'], 'icon' => 'arrow', 'quiet' => true, 'compact' => true,
                    'ariaLabel' => 'View ' . $request['reference'] . ' for ' . $request['label'],
                ]],
            ];
        }
        foreach ($locations as $location) {
            $availability = $location['status'] === 'Enabled' ? 'Available now' : $location['badge']['badge'];
            $rows[] = [
                'name' => $location['label'],
                'subtitle' => $location['address'],
                'status' => $location['status'],
                'cells' => [
                    ['badge' => 'Approved', 'tone' => 'success'],
                    $availability . ' · ' . $location['period'],
                    $location['radius'],
                ],
            ];
        }

        $matches = array_filter($rows, static function (array $row) use ($filters): bool {
            $statusMatches = match ($filters['status']) {
                '' => true,
                'Approved' => $row['status'] !== 'Pending',
                default => $row['status'] === $filters['status'],
            };
            return $statusMatches && ($filters['q'] === ''
                || mb_stripos($row['name'] . ' ' . ($row['subtitle'] ?? ''), $filters['q']) !== false);
        });

        return [
            'locationSearch' => $filters + ['path' => $path, 'resetUrl' => site_url($path), 'label' => 'Location name or address',
                'statuses' => self::FILTER_STATUSES, 'statusLabels' => ['Enabled' => 'Available now', 'Off' => 'Disabled'],
                'activeCount' => (int) ($filters['q'] !== '') + (int) ($filters['status'] !== '')],
            'locationCollection' => [
                'key' => 'my-saved-work-locations', 'heading' => 'Work locations', 'nameColumn' => 'Location',
                'columns' => ['Status', 'Availability', 'Radius'], 'responsiveRows' => true,
                'identityView' => 'App\\Modules\\Attendance\\Views\\work_location_identity',
                'rows' => $matches,
                'meta' => RecordQuery::countLabel(count($matches), count($rows), 'location', 'locations'),
                'empty' => $rows === [] ? 'No work locations yet.' : 'No work locations match these filters.',
            ],
        ];
    }

    public function prepare(array $requests, array $locations, string $now, DateTimeZone $zone, string $path): array
    {
        $encryption = new EmployeeRecordEncryption();
        $pending = $reviewed = $approved = $inactive = [];
        $currentByKey = [];

        foreach ($locations as $location) {
            $status = AttendanceLocationPeriod::status($location, $now);
            [$label, $tone] = match ($status) {
                'Enabled' => ['Available for Tap In and Tap Out', 'success'],
                'Scheduled' => ['Scheduled', 'info'],
                'Expired' => ['Expired', 'neutral'],
                default => ['Disabled', 'neutral'],
            };
            $address = null;
            try {
                $address = EmployeeAttendanceLocations::locationDetails($location)['address'] ?? null;
            } catch (DomainException) {
                if ($status === 'Enabled') {
                    [$label, $tone] = ['Location temporarily unavailable', 'danger'];
                    $status = 'Unavailable';
                }
            }

            $key = $location['location_key'];
            $record = [
                'locationKey' => $key, 'label' => $location['label'], 'address' => $address, 'status' => $status,
                'period' => $this->periodLabel(AttendanceLocationPeriod::display($location)),
                'radius' => AttendanceGeofence::radiusLabel((int) $location['radius_m']) . ' km',
                'badge' => ['badge' => $label, 'tone' => $tone],
            ];
            $currentByKey[$key] = $record;
            if ($status === 'Enabled') {
                $approved[] = $record;
            } else {
                $inactive[] = $record;
            }
        }

        foreach ($requests as $request) {
            [$label, $tone] = match ($request['status']) {
                'pending' => ['Pending HR approval', 'warning'],
                'approved' => ['Approved by HR', 'success'],
                'declined' => ['Declined', 'danger'],
                default => [ucfirst($request['status']), 'neutral'],
            };
            $note = null;
            if ($request['review_ciphertext'] !== null) {
                try {
                    $note = $encryption->open($request['review_ciphertext']);
                } catch (DomainException) {
                    $note = 'The review reason is temporarily unavailable.';
                }
            }
            $reference = (int) $request['id'];
            $anchor = 'location-request-' . $reference;
            $wasApproved = $request['status'] === 'approved';
            $record = [
                'anchor' => $anchor, 'reference' => 'Request #' . $reference,
                'href' => site_url($path) . "?request=$reference#$anchor",
                'label' => $request['label'],
                'period' => $this->periodLabel($request),
                'submitted' => $this->timestamp($request['submitted_at'], $zone),
                'reviewed' => $this->timestamp($request['reviewed_at'], $zone),
                'badge' => ['badge' => $label, 'tone' => $tone],
                'reviewNote' => $note,
                'currentLocation' => $wasApproved ? ($currentByKey[$request['approved_location_key'] ?? ''] ?? null) : null,
                'message' => match ($request['status']) {
                    'pending' => 'HR needs to review this pin before this location can be used for attendance.',
                    'declined' => 'You can submit another request with the updated location details.',
                    default => null,
                },
                'wasApproved' => $wasApproved,
            ];
            if ($request['status'] === 'pending') {
                $pending[] = $record;
            } else {
                $reviewed[] = $record;
            }
        }

        return compact('pending', 'reviewed') + ['locations' => array_merge($approved, $inactive)];
    }

    private function timestamp(?string $instant, DateTimeZone $zone): ?array
    {
        if ($instant === null) {
            return null;
        }
        $date = (new DateTimeImmutable($instant, new DateTimeZone('UTC')))->setTimezone($zone);
        return ['iso' => $date->format(DATE_ATOM), 'label' => $date->format('d-m-Y, g:i a T')];
    }

    private function periodLabel(array $period): string
    {
        if ($period['starts_on'] === null) {
            return 'Ongoing';
        }

        $start = display_date($period['starts_on']);
        return $period['starts_on'] === $period['ends_on'] ? $start : $start . ' to ' . display_date($period['ends_on']);
    }
}
