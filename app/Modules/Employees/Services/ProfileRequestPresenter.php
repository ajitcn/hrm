<?php

namespace App\Modules\Employees\Services;

use DateTimeImmutable;
use DateTimeZone;

final class ProfileRequestPresenter
{
    private const STATUSES = [
        'pending' => ['label' => 'Pending', 'tone' => 'warning'],
        'approved' => ['label' => 'Approved', 'tone' => 'success'],
        'rejected' => ['label' => 'Rejected', 'tone' => 'danger'],
    ];

    public function prepare(array $requests, array $employee, DateTimeZone $zone, bool $canReview, mixed $filter): array
    {
        $status = is_string($filter) && isset(self::STATUSES[$filter]) ? $filter : '';
        $counts = array_fill_keys(array_keys(self::STATUSES), 0);
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        $rows = [];
        foreach ($requests as $request) {
            $state = $request['status'];
            if (isset($counts[$state])) {
                ++$counts[$state];
            }
            if ($status !== '' && $state !== $status) {
                continue;
            }
            $previous = json_decode($request['previous_values'], true, flags: JSON_THROW_ON_ERROR) ?: [];
            $requested = json_decode($request['changes'], true, flags: JSON_THROW_ON_ERROR) ?: [];
            $pending = $state === 'pending';
            $fields = [];
            $stale = false;
            foreach (array_intersect_key($requested, ProfileChanges::FIELDS) as $key => $value) {
                $before = $previous[$key] ?? null;
                $fields[] = [
                    'label' => ProfileChanges::FIELDS[$key],
                    'before' => match ($before) { '' => 'Not recorded', null => 'Unavailable', default => $before },
                    'after' => $value === '' ? 'Clear field' : $value,
                    'cleared' => $value === '',
                ];
                if ($pending && $before !== null && ($profile[$key] ?? '') !== $before) {
                    $stale = true;
                }
            }
            $id = (int) $request['id'];
            $rows[] = compact('id', 'fields', 'pending', 'stale') + [
                'anchor' => "profile-request-$id", 'editor' => "review-profile-request-$id",
                'status' => self::STATUSES[$state] ?? ['label' => ucfirst($state), 'tone' => 'neutral'],
                'submitted' => $this->date($request['created_at'], $zone),
                'reviewed' => $request['reviewed_at'] === null ? null : $this->date($request['reviewed_at'], $zone),
                'canReview' => $canReview && $pending,
            ];
        }
        usort($rows, static fn (array $a, array $b): int => [$b['pending'], $b['id']] <=> [$a['pending'], $a['id']]);

        return compact('rows', 'status', 'counts') + [
            'options' => self::STATUSES, 'total' => count($requests), 'shown' => count($rows),
            'activeFilterCount' => (int) ($status !== ''),
        ];
    }

    private function date(string $instant, DateTimeZone $zone): array
    {
        $date = new DateTimeImmutable($instant, new DateTimeZone('UTC'));

        return ['iso' => $date->format(DATE_ATOM), 'label' => $date->setTimezone($zone)->format('d-m-Y, H:i T')];
    }
}
