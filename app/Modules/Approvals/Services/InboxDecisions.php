<?php

namespace App\Modules\Approvals\Services;

use App\Modules\Attendance\Models\OvertimeRequestModel;
use App\Modules\Attendance\Services\OvertimeRequests;
use App\Modules\Attendance\Services\WorkFromHome;
use App\Modules\Leave\Services\LeaveWorkflow;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Work\Services\Timesheets;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class InboxDecisions
{
    public function __construct(private BaseConnection $db)
    {
    }

    // Rebuild these choices from the authorized page on POST. Never accept scope or a target status from the form.
    public function choices(array $rows, ?array $timesheetBranches): array
    {
        $choices = [];
        foreach (array_slice($rows, 0, 25) as $row) {
            $kind = $row['kind'];
            if (! in_array($kind, ['leave', 'wfh', 'overtime', 'timesheet'], true)
                || ! in_array($row['status'], ['pending', 'cancel_pending'], true) || $row['staged'] !== null
                || ($kind === 'timesheet' && $timesheetBranches === [])) {
                continue;
            }
            $label = $row['status'] === 'cancel_pending' ? 'Leave cancellation' : ApprovalInboxPresenter::TYPES[$kind];
            $date = $kind === 'leave' ? display_date($row['begins']) . ' – ' . display_date($row['finishes']) : display_date($row['title']);
            $amount = $row['review_minutes'] === null ? str_replace('_', ' ', (string) $row['review_portion']) : $row['review_minutes'] . ' min';
            $key = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
            $choices[$key] = ['row' => $row, 'label' => $label . ' #' . $row['request_id'],
                'summary' => $row['person'] . ' · ' . $row['branch'] . ' · ' . $date . ' · ' . $amount];
        }
        return $choices;
    }

    public function decide(array $org, array $scope, int $actor, array $permissions, array $sources, ?array $timesheetBranches,
        array $choices, array $input): void
    {
        $keys = $input['selected'] ?? [];
        $decision = $input['decision'] ?? '';
        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        if (! is_array($keys) || ! $keys || count($keys) > 25 || ! in_array($decision, ['approve', 'reject'], true)
            || ($decision === 'reject' && count($keys) !== 1) || mb_strlen($reason) < 3 || mb_strlen($reason) > 200) {
            throw new DomainException('Select requests and give a reason of 3–200 characters. Reject one request at a time.');
        }
        $batch = [];
        foreach ($keys as $key) {
            if (! is_string($key) || ! isset($choices[$key]) || isset($batch[$key])) {
                throw new DomainException('The inbox changed. Refresh and select the requests again.');
            }
            $batch[$key] = $choices[$key]['row'];
        }
        $approve = $decision === 'approve';
        (new Administration($this->db))->write(function () use ($org, $scope, $actor, $permissions, $sources, $timesheetBranches, $batch, $reason, $decision, $approve): void {
            (new OrganizationReadModel($this->db))->lock($scope);
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            foreach ($batch as $row) {
                $kind = $row['kind'];
                $id = (int) $row['request_id'];
                $branches = $sources[$kind]['branches'];
                if ($kind === 'leave') {
                    (new LeaveWorkflow($this->db))->review($org, $scope, $actor, $id, $row['status'], $decision, $reason, $now);
                } elseif ($kind === 'timesheet') {
                    (new Timesheets($this->db))->review($scope, $timesheetBranches, $actor, $id, $approve ? 'approved' : 'rejected', $reason);
                } elseif ($kind === 'wfh') {
                    (new WorkFromHome($this->db))->decide($scope, $org, $branches, null, $actor, $id,
                        ['decision' => $approve ? 'approved' : 'declined', 'reason' => $reason]);
                } elseif ($kind === 'overtime') {
                    $record = (new OvertimeRequestModel($this->db))->record($scope, $id, $branches, null)
                        ?? throw new DomainException('Overtime request unavailable.');
                    (new OvertimeRequests($this->db))->change($org, $record, $branches, $permissions, $actor,
                        ['action' => $approve ? 'approve' : 'decline', 'reason' => $reason, 'revision' => (string) $row['review_revision']]);
                }
            }
        });
    }
}
