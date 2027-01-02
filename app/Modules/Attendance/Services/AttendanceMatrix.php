<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Access\Services\AdminAccess;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;

final class AttendanceMatrix
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function prepare(array $rows, array $period, array $org, array $scope, ?array $branches, int $actor): array
    {
        $access = AdminAccess::organizationAccess($actor, $org);
        $reviews = AdminAccess::intersectBranches($branches, AdminAccess::branchesFor($access, 'attendance_review'));
        $days = $people = [];
        for ($day = new DateTimeImmutable($period['from']); $day->format('Y-m-d') <= $period['to']; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = $day->format('D d');
        }
        $base = "organization/{$org['id']}/attendance";
        $collection = ['rows' => $rows];
        $forms = (new AttendanceResolution($this->db))->attach($collection, $org, $scope, $reviews, $actor, false,
            AdminAccess::branchesFor($access, 'leave'));
        $editors = array_column($forms, 'hidden', 'id');
        foreach ($collection['rows'] as $row) {
            $id = $row['employeeId'] . '-' . $row['branchId'];
            $people[$id] ??= ['name' => $row['name'], 'branch' => $row['branch'], 'cells' => array_fill_keys(array_keys($days), null)];
            $status = AttendanceRegisterSummary::statusCell($row);
            $action = $row['actions'][0] ?? [];
            $editor = $editors[ltrim($action['href'] ?? '', '#')] ?? null;
            $label = $row['open'] ? 'Open' : ($row['leave'] ? 'Leave' : $status['badge']);
            $people[$id]['cells'][$row['date']] = [
                'text' => ['Present' => 'P', 'Absent' => 'A', 'Weekly off' => 'WO', 'Half-day' => 'HD', 'Holiday' => 'H',
                    'Leave' => 'L', 'Open' => 'IN', 'Needs verification' => '?'][$label] ?? $label,
                'tone' => $status['tone'], 'editor' => ! empty($action['editor']),
                'title' => $row['name'] . ' · ' . display_date($row['date']) . ' · ' . $status['badge'] . ' · ' . ($action['label'] ?? 'View day'),
                'href' => $action['href'] ?? site_url($base) . '?' . http_build_query(['branch' => $row['branchId'], 'date' => $row['date'], 'q' => $row['name']]),
                'selection' => $editor ? json_encode($editor, JSON_THROW_ON_ERROR) : null,
            ];
        }
        return compact('days', 'people', 'forms') + ['batchPath' => "$base/propose-times"];
    }
}
