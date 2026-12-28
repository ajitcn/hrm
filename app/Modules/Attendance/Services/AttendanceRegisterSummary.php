<?php

namespace App\Modules\Attendance\Services;

final class AttendanceRegisterSummary
{
    public const FILTERS = [
        'half' => 'Half-day',
        'worked' => 'Recorded work', 'absent' => 'Confirmed absence', 'leave' => 'Approved leave',
        'off' => 'Holiday or weekly off', 'review' => 'Needs verification', 'open' => 'Open sessions',
        'late' => 'Late arrival', 'early' => 'Early departure',
    ];
    private const TONES = [
        'half' => 'warning',
        'worked' => 'success', 'absent' => 'danger', 'leave' => 'info', 'off' => 'neutral', 'review' => 'warning',
        'open' => 'warning', 'late' => 'warning', 'early' => 'warning', 'scheduled' => 'neutral', 'awaiting' => 'neutral',
    ];
    private const DAY_LABELS = [
        'half' => 'Half-day',
        'worked' => 'Worked', 'absent' => 'Absent', 'leave' => 'Leave', 'off' => 'Off',
        'review' => 'To verify', 'open' => 'Open', 'late' => 'Late', 'early' => 'Early',
        'scheduled' => 'Scheduled', 'awaiting' => 'Awaiting Tap In',
    ];
    public const CALENDAR_LEGEND = [
        'success' => 'Worked', 'danger' => 'Absent', 'info' => 'Approved leave', 'warning' => 'Needs verification',
    ];

    private array $totals = ['records' => 0, 'minutes' => 0];
    private array $days = [];
    private array $reviewReasons = [];

    public function add(array $row, bool $showDayEntries): void
    {
        $date = $row['date'];
        $this->totals['records']++;
        $this->days[$date]['records'] = ($this->days[$date]['records'] ?? 0) + 1;
        $this->totals['minutes'] += $row['minutes'] ?? 0;
        if ($row['minutes'] !== null) {
            $this->days[$date]['minutes'] = ($this->days[$date]['minutes'] ?? 0) + $row['minutes'];
        }
        foreach (self::FILTERS as $key => $label) {
            if (self::matches($row, $key)) {
                $this->totals[$key] = ($this->totals[$key] ?? 0) + 1;
                $this->days[$date][$key] = ($this->days[$date][$key] ?? 0) + 1;
            }
        }
        $planned = match ($row['status']) {
            'Scheduled' => 'scheduled', 'Awaiting Tap In' => 'awaiting', default => null,
        };
        if ($planned !== null) {
            $this->days[$date][$planned] = ($this->days[$date][$planned] ?? 0) + 1;
        }
        if ($row['review'] !== null) {
            $reason = $row['review'];
            $this->reviewReasons[$reason] = ($this->reviewReasons[$reason] ?? 0) + 1;
        }
        if ($showDayEntries) {
            $this->days[$date]['entries'][] = [
                'status' => self::statusCell($row), 'branch' => $row['branch'],
                'punches' => [
                    'Tap In' => $row['calendarIn'] ?? '—',
                    'Tap Out' => $row['calendarOut'] ?? ($row['open'] ? 'Open' : '—'),
                    'Total work' => $row['minutes'] === null ? '—' : self::duration($row['minutes']),
                    ...(! isset($row['hoursComparison']) ? [] : [
                        'Target' => self::duration($row['hoursComparison']['target']),
                        'Shortfall' => self::duration($row['hoursComparison']['shortfall']),
                        'Extra' => self::duration($row['hoursComparison']['extra']),
                    ]),
                ],
                'corrected' => $row['corrected'], 'review' => $row['review'],
            ];
        }
    }

    public function totals(): array
    {
        return $this->totals + array_fill_keys(array_keys(self::FILTERS), 0);
    }

    public function reasons(): array
    {
        arsort($this->reviewReasons);
        return $this->reviewReasons;
    }

    public function day(string $date): array
    {
        $counts = $this->days[$date] ?? [];
        $tags = [];
        foreach (self::DAY_LABELS as $key => $label) {
            if (isset($counts[$key])) {
                $tags[] = ['badge' => $label . ' ' . $counts[$key], 'tone' => self::TONES[$key], 'status' => $key];
            }
        }
        return [
            'records' => $counts['records'] ?? 0, 'tags' => $tags, 'entries' => $counts['entries'] ?? [],
            'time' => isset($counts['minutes']) ? self::duration($counts['minutes']) : '—',
            'tone' => match (true) {
                isset($counts['review']) || isset($counts['half']) => 'warning',
                isset($counts['absent']) => 'danger',
                isset($counts['leave']) => 'info',
                isset($counts['worked']) => 'success',
                default => 'neutral',
            },
        ];
    }

    public static function matches(array $row, string $status): bool
    {
        return match ($status) {
            'worked' => $row['worked'],
            'half' => $row['status'] === 'Half-day',
            'absent' => $row['status'] === 'Absent',
            'leave' => $row['leave'],
            'off' => in_array($row['status'], ['Holiday', 'Weekly off'], true),
            'review' => $row['review'] !== null,
            'open' => $row['open'],
            'late' => $row['late'],
            'early' => $row['early'],
            default => true,
        };
    }

    public static function statusCell(array $row): array
    {
        $tone = match (true) {
            $row['review'] !== null || $row['open'] || $row['status'] === 'Half-day' => 'warning',
            $row['status'] === 'Absent' => 'danger',
            $row['status'] === 'Present' => 'success',
            $row['leave'] => 'info',
            default => 'neutral',
        };
        return ['badge' => $row['status'], 'tone' => $tone];
    }

    public static function duration(int $minutes): string
    {
        return intdiv($minutes, 60) . 'h ' . ($minutes % 60) . 'm';
    }
}
