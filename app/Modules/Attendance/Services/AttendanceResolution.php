<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceReviewModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class AttendanceResolution
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function attach(
        array &$collection, array $org, array $scope, ?array $branches, int $actor, bool $monthEnd, ?array $leaveBranches
    ): array {
        $ids = array_filter(array_column($collection['rows'], 'sessionId'));
        if (! $ids) {
            return [];
        }
        $access = new AttendanceReviewAccess($this->db, $org, $actor);
        $sessions = array_column((new AttendanceReviewModel($this->db))->correctionCandidates($scope, $branches, $ids), null, 'id');
        $base = "organization/{$org['id']}";
        $forms = [];
        foreach ($collection['rows'] as &$row) {
            $session = $sessions[$row['sessionId'] ?? 0] ?? null;
            if (! $session) {
                if (! $monthEnd && ! empty($row['sessionId'])) {
                    $row['comparison'] = 'Correction unavailable for this employee or branch.';
                }
                continue;
            }
            $branch = (int) $session['branch_id'];
            $employee = ['user_id' => $session['user_id'], 'branch_id' => $session['home']];
            $own = (int) $session['user_id'] === $actor;
            if (! $own && ! $access->canPropose($employee, $branch)) {
                $row['comparison'] = 'Attendance review access required for this employee.';
                continue;
            }
            $id = 'resolve-time-' . $session['id'];
            $date = $session['work_date'];
            $missing = $session['out_utc'] === null;
            if ($own && $session['pending'] === null) {
                $action = ['label' => 'Correct my time', 'icon' => 'clock',
                    'href' => $missing ? MissedCheckout::requestUrl((int) $session['id']) : site_url('my-attendance/corrections') . '#correction-form'];
            } elseif ($session['pending'] !== null) {
                if ($branch !== (int) $session['pending_branch']) {
                    $row['comparison'] = 'A correction is already pending for this work date.';
                    continue;
                }
                $pending = (int) $session['pending'];
                $action = ['label' => 'View correction', 'icon' => 'audit',
                    'href' => $own ? MissedCheckout::reviewUrl($pending)
                        : site_url("$base/attendance/corrections") . "?request=$pending#review-correction-$pending"];
            } else {
                $action = ['label' => $missing ? 'Resolve Tap Out' : 'Correct times', 'href' => '#' . $id, 'icon' => 'clock', 'editor' => true];
                $zone = new DateTimeZone($session['timezone']);
                $arrival = (new DateTimeImmutable($session['in_utc']))->setTimezone($zone);
                $departure = $missing ? null : (new DateTimeImmutable($session['out_utc']))->setTimezone($zone);
                $leave = $leaveBranches === null || in_array($branch, $leaveBranches, true);
                $forms[] = [
                    'direct' => $access->canApplyDirectly($employee, $branch),
                    'id' => $id, 'name' => $session['name'] . ' · ' . ($row['subtitle'] ?? $row['number'] ?? 'Record #' . $session['employee_id']),
                    'arrival' => $arrival->format('d-m-Y, g:i a T'),
                    'title' => $missing ? 'Resolve missing Tap Out' : 'Correct attendance times',
                    'departure' => $departure?->format('d-m-Y, g:i a T'),
                    'out' => $departure?->format('H:i') ?? '',
                    'in' => $arrival->format('H:i'), 'path' => "$base/attendance/propose-times",
                    'hidden' => [
                        'original_out' => $session['out_utc'] ?? '',
                        'session' => (string) $session['id'], 'employee' => (string) $session['employee_id'], 'branch' => (string) $branch,
                        'date' => $date, 'key' => bin2hex(random_bytes(16)), 'origin' => $monthEnd ? 'month' : 'day',
                    ],
                    'leave' => $leave ? site_url("$base/leave") . '?' . http_build_query(['branch' => $branch, 'q' => $session['name']]) : null,
                    'holidays' => $leave ? site_url("$base/leave/holidays") . '?' . http_build_query([
                        'scope' => $branch, 'year' => substr($date, 0, 4), 'month' => (int) substr($date, 5, 2),
                    ]) : null,
                ];
            }
            $collection['readOnly'] = false;
            $row['actions'] = [$action + ['compact' => true], ...($monthEnd ? [] : ($row['actions'] ?? []))];
        }
        return $forms;
    }
}
