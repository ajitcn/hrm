<?php

namespace App\Modules\Leave\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;

final class LeaveCalendarPresenter
{
    public static function month(mixed $input, int $fallback): int
    {
        return filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]) ?: $fallback;
    }

    public function prepare(
        array $holidays, array $events, array $branchNames, string $path, int $year, int $month, DateTimeImmutable $today,
        string $selectedBranch, string $search, bool $canUpdate, bool $canArchive, ?array $updateBranches = null, ?array $archiveBranches = null,
    ): array {
        $entries = [
            ...array_map(fn (array $row): array => $this->entry($row, 'Holiday', (int) $row['branch_key'], $row['work_date'], $branchNames), $holidays),
            ...array_map(fn (array $row): array => $this->entry($row, 'Event', (int) $row['branch_id'], $row['event_date'], $branchNames), $events),
        ];
        $total = count($entries);
        $entries = array_values(array_filter($entries, static fn (array $entry): bool =>
            ($selectedBranch === '' || (int) $selectedBranch === $entry['branchId'])
                && ($search === '' || mb_stripos($entry['name'], $search) !== false)));
        usort($entries, static fn (array $a, array $b): int => [$a['date'], $a['branchId'], $a['type'], $a['name']]
            <=> [$b['date'], $b['branchId'], $b['type'], $b['name']]);

        foreach ($entries as &$entry) {
            $holiday = $entry['type'] === 'Holiday';
            $entry['canUpdate'] = $canUpdate && ($updateBranches === null || in_array($entry['branchId'], $updateBranches, true));
            $entry['canArchive'] = $canArchive && ($archiveBranches === null || in_array($entry['branchId'], $archiveBranches, true));
            $entry['editBranchNames'] = $updateBranches === null ? $branchNames : array_intersect_key($branchNames, array_flip($updateBranches));
            $entry['canUseCompanyScope'] = $updateBranches === null;
            $entry['actionLabel'] = $holiday || ! $entry['canUpdate'] ? 'Archive' : 'Edit';
            $entry['editor'] = match (true) {
                ! $holiday && $entry['canUpdate'] => '#edit-event-' . $entry['id'],
                $entry['canArchive'] => ($holiday ? '#archive-holiday-' : '#archive-event-') . $entry['id'],
                default => null,
            };
        }
        unset($entry);
        $rows = array_map(static fn (array $entry): array => [
            'name' => $entry['name'],
            'cells' => [['date' => $entry['date']], ['badge' => $entry['type'], 'active' => $entry['type'] === 'Holiday'], $entry['branchName']],
            'actions' => $entry['editor'] !== null ? [[
                'label' => $entry['actionLabel'],
                'ariaLabel' => $entry['actionLabel'] . ' ' . $entry['name'],
                'href' => $entry['editor'], 'editor' => true, 'quiet' => true, 'compact' => true,
            ]] : [],
        ], $entries);
        $first = $today->setDate($year, $month, 1);
        $shownMonth = $first->format('Y-m');
        $days = array_fill(0, (int) $first->format('N') - 1, null);
        $byDate = [];
        foreach ($entries as $entry) {
            $byDate[$entry['date']][] = $entry;
        }
        for ($day = 1, $count = (int) $first->format('t'); $day <= $count; $day++) {
            $date = $first->setDate($year, $month, $day);
            $iso = $date->format('Y-m-d');
            $days[] = [
                'number' => $day, 'date' => $iso, 'label' => $date->format('d-m-Y'),
                'today' => $iso === $today->format('Y-m-d'), 'entries' => $byDate[$iso] ?? [],
            ];
        }
        $padded = (int) ceil(count($days) / 7) * 7;
        $filters = array_filter(['scope' => $selectedBranch, 'q' => $search], static fn (string $value): bool => $value !== '');
        $link = static fn (DateTimeImmutable $date): string => site_url($path) . '?' . http_build_query([
            'year' => $date->format('Y'), 'month' => $date->format('n'),
        ] + $filters);

        return [
            'collection' => [
                'key' => 'holidays', 'heading' => "Calendar entries in $year", 'columns' => ['Date', 'Type', 'Scope'], 'rows' => $rows,
                'readOnly' => ! $canUpdate && ! $canArchive, 'meta' => RecordQuery::countLabel(count($rows), $total, 'entry', 'entries'),
                'empty' => $total === 0 ? 'No dates have been added for this year.' : 'No entries match these filters.',
            ],
            'calendar' => [
                'heading' => $first->format('F Y'),
                'weeks' => array_chunk(array_pad($days, $padded, null), 7),
                'previous' => $shownMonth === '2000-01' ? null : $link($first->modify('-1 month')),
                'next' => $shownMonth === '9998-12' ? null : $link($first->modify('+1 month')),
                'today' => $link($today),
                'defaultDate' => $shownMonth === $today->format('Y-m') ? $today->format('Y-m-d') : $first->format('Y-m-d'),
            ],
            'editors' => array_filter($entries, static fn (array $entry): bool => $entry['editor'] !== null),
        ];
    }

    private function entry(array $row, string $type, int $branch, string $date, array $branchNames): array
    {
        $branchName = $branch === 0 ? 'Company-wide' : ($branchNames[$branch] ?? 'Archived branch');
        return [
            'id' => (int) $row['id'], 'name' => $row['name'], 'date' => $date, 'type' => $type,
            'branchId' => $branch, 'branchName' => $branchName,
            'label' => $type . ' · ' . $row['name'] . ' · ' . $branchName,
            'colorClass' => $type === 'Holiday' ? 'holiday-month-holiday' : 'holiday-month-event',
            'description' => $row['description'] ?? '', 'revision' => $row['revision'] ?? null,
        ];
    }
}
