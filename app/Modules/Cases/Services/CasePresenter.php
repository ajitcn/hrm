<?php

namespace App\Modules\Cases\Services;

use App\Libraries\RecordQuery;
use App\Modules\Cases\Models\ConfidentialCaseModel;
use DateTimeImmutable;
use DateTimeZone;

final class CasePresenter
{
    public function inbox(array $cases, string $path, string $audience, array $filters, array $reviewers = []): array
    {
        $routing = $audience === 'routing';
        $rows = [];
        foreach ($cases as $case) {
            $reference = 'Case #' . $case['id'];
            $status = CaseWorkflow::STATUSES[$case['status']];
            if (! RecordQuery::applies($filters, "$reference {$case['branch_name']}", $status)) {
                continue;
            }
            $cells = [
                $this->statusBadge($case['status']),
                $case['branch_name'],
                ['date' => $case['submitted_at'], 'dateLabel' => $this->time($case['submitted_at'], $case['timezone'])],
                ['date' => $case['updated_at'], 'dateLabel' => $this->time($case['updated_at'], $case['timezone'])],
            ];
            if ($routing) {
                $reviewersForBranch = ($reviewers[$case['branch_id']] ?? []) + ($reviewers[0] ?? []);
                $cells[] = $case['assignee_id'] === null ? 'Unassigned' : ($reviewersForBranch[$case['assignee_id']] ?? 'Reviewer access unavailable');
            }
            $rows[] = [
                'name' => $reference, 'cells' => $cells,
                'actions' => [[
                    'label' => $routing ? 'Assignment details' : 'Open case', 'ariaLabel' => ($routing ? 'Assignment details for ' : 'Open ') . $reference,
                    'href' => site_url($path . '/' . $case['id'] . ($routing ? '/routing' : '')), 'quiet' => true, 'compact' => true,
                ]],
            ];
        }
        $heading = match ($audience) {
            'shared' => 'Shared confidential cases', 'routing' => 'Case assignment', 'review' => 'Assigned to me', default => 'My case submissions',
        };
        $queue = match ($audience) {
            'routing' => ['view' => 'routing'], 'review' => ['view' => 'assigned'], default => [],
        };
        return [
            'collection' => [
                'key' => "cases-$audience", 'heading' => $heading, 'nameColumn' => 'Case',
                'columns' => ['Status', 'Branch', 'Submitted', 'Last updated', ...($routing ? ['Reviewer'] : [])],
                'responsiveRows' => true,
                'rows' => $rows, 'meta' => RecordQuery::countLabel(count($rows), count($cases), 'case', 'cases'),
                'empty' => $cases === [] ? 'No cases in this queue.' : 'No cases match these filters.',
            ],
            'searchForm' => $filters + [
                'path' => $path, 'label' => 'Case number or branch', 'statuses' => array_values(CaseWorkflow::STATUSES),
                'activeCount' => (int) ($filters['q'] !== '') + (int) ($filters['status'] !== ''),
                'resetUrl' => site_url($path) . ($queue === [] ? '' : '?' . http_build_query($queue)),
                'hidden' => $queue,
            ],
            'statusLinks' => $audience === 'employee' ? [] : $this->statusLinks($cases, $path, $filters, $queue),
        ];
    }

    private function statusLinks(array $cases, string $path, array $filters, array $scope): array
    {
        if ($filters['q'] !== '') {
            $scope['q'] = $filters['q'];
        }

        $url = site_url($path);
        $counts = array_count_values(array_column($cases, 'status'));
        $links = [[
            'label' => 'All cases', 'count' => count($cases), 'active' => $filters['status'] === '',
            'url' => $scope === [] ? $url : $url . '?' . http_build_query($scope),
        ]];
        foreach (CaseWorkflow::STATUSES as $key => $label) {
            $count = $counts[$key] ?? 0;
            $active = $filters['status'] === $label;
            if ($count > 0 || $active) {
                $links[] = [
                    'label' => $label, 'count' => $count, 'active' => $active,
                    'url' => $url . '?' . http_build_query($scope + ['status' => $label]),
                ];
            }
        }
        return count($links) > 1 ? $links : [];
    }

    public function detail(array $data, string $audience, string $path): array
    {
        $case = $data['case'];
        $status = $case['status'];
        $zone = $data['zone'];
        $data['category'] = CaseWorkflow::CATEGORIES[$data['caseText']['category']];
        $data['history'] = $this->history($audience === 'review' ? array_reverse($data['history']) : $data['history'], $zone);
        $data['files'] = array_map(fn (array $file): array => [
            'label' => 'Evidence #' . $file['id'], 'uploaded' => $this->time($file['uploaded_at'], $zone),
            'url' => site_url("$path/evidence/{$file['id']}"),
        ], $data['files']);
        $data['canAttach'] = $status !== 'closed';
        $data['evidenceAccessNote'] = $case['review_mode'] === ConfidentialCaseModel::REVIEW_SHARED
            ? 'The submitter and authorized reviewers can view this file.'
            : 'The submitter and assigned reviewer can view this file.';
        $data['statusBadge'] = $this->statusBadge($status);
        $data['submitted'] = $this->time($case['submitted_at'], $zone);
        $data['caseActions'] = [];
        if ($audience === 'employee') {
            $data['primaryCaseAction'] = null;
            $data['casePageActions'] = [
                ['label' => 'Back to cases', 'href' => site_url('my-cases'), 'icon' => 'list', 'quiet' => true],
            ];
            if ($data['canAttach']) {
                $replyLabel = $status === 'resolved' ? 'Reply and reopen' : 'Add information';
                $data['caseActions']['respond'] = ['label' => $replyLabel, 'fieldLabel' => 'Information for the reviewer'];
                $data['primaryCaseAction'] = [
                    'label' => $replyLabel, 'href' => '#case-respond', 'icon' => 'edit', 'editor' => true,
                ];
                array_unshift($data['casePageActions'], [
                    'label' => 'Add evidence', 'href' => '#case-evidence', 'icon' => 'file', 'editor' => true,
                ]);
            }
        }
        if ($audience === 'review') {
            $canReviewNow = $status === 'in_review'
                || ($status === 'submitted' && $case['review_mode'] === ConfidentialCaseModel::REVIEW_SHARED);
            if ($canReviewNow) {
                $data['caseActions']['request_info'] = ['label' => 'Request information', 'fieldLabel' => 'Question for the employee'];
            }
            if ($canReviewNow || $status === 'awaiting_employee') {
                $data['caseActions']['resolve'] = ['label' => 'Record resolution', 'fieldLabel' => 'Resolution shared with the employee'];
            }
            if ($status === 'resolved') {
                $data['caseActions']['close'] = ['label' => 'Close case', 'fieldLabel' => 'Closure note shared with the employee'];
            }
        }
        return $data;
    }

    public function reviewPageActions(array $data, string $inboxUrl): array
    {
        $actions = [];
        foreach (['resolve' => 'edit', 'close' => 'archive', 'request_info' => 'mail'] as $key => $icon) {
            if (isset($data['caseActions'][$key])) {
                $actions[] = [
                    'label' => $data['caseActions'][$key]['label'], 'href' => '#case-' . $key,
                    'editor' => true, 'icon' => $icon,
                ];
            }
        }
        if ($data['canAttach']) {
            $actions[] = ['label' => 'Add evidence', 'href' => '#case-evidence', 'editor' => true, 'icon' => 'file'];
        }
        $actions[] = ['label' => 'Back to cases', 'href' => $inboxUrl, 'quiet' => true, 'icon' => 'list'];

        return ['primaryRecordAction' => $actions[0], 'secondaryRecordActions' => array_slice($actions, 1)];
    }

    public function routing(array $data): array
    {
        $data['history'] = $this->history($data['history'], $data['zone']);
        $data['statusBadge'] = $this->statusBadge($data['case']['status']);
        $data['submitted'] = $this->time($data['case']['submitted_at'], $data['zone']);
        return $data;
    }

    private function statusBadge(string $status): array
    {
        return [
            'badge' => CaseWorkflow::STATUSES[$status],
            'tone' => match ($status) {
                'submitted', 'awaiting_employee' => 'warning',
                'in_review' => 'info',
                'resolved' => 'success',
                default => 'neutral',
            },
        ];
    }

    private function history(array $entries, string $zone): array
    {
        return array_map(function (array $event) use ($zone): array {
            $label = match ($event['kind']) {
                'submitted' => 'Case submitted', 'routed' => 'Reviewer assigned or changed', 'respond' => 'Employee added information',
                'request_info' => 'Reviewer requested information', 'resolve' => 'Resolution recorded', 'close' => 'Case closed',
                'evidence_added' => 'Evidence added', 'evidence_downloaded' => 'Evidence downloaded',
                default => 'Case updated',
            };
            $status = CaseWorkflow::STATUSES[$event['next_status'] ?? ''] ?? '';
            $audit = [];
            $previousStatus = CaseWorkflow::STATUSES[$event['previous_status'] ?? ''] ?? '';
            if ($previousStatus !== '' && $status !== $previousStatus) {
                $status = "$previousStatus → $status";
            }
            if (isset($event['actor_id'])) {
                $audit[] = 'Account #' . $event['actor_id'];
            }
            if ($event['kind'] === 'routed' && isset($event['next_assignee'])) {
                $previous = isset($event['previous_assignee']) ? '#' . $event['previous_assignee'] : 'Unassigned';
                $audit[] = 'Reviewer ' . $previous . ' → #' . $event['next_assignee'];
            }
            if (isset($event['evidence_id'])) {
                $audit[] = 'Evidence #' . $event['evidence_id'];
            }
            return [
                'label' => $label, 'date' => $this->time($event['occurred_at'], $zone), 'instant' => $event['occurred_at'],
                'note' => $event['note'] ?? '', 'status' => $status, 'audit' => implode(' · ', $audit),
            ];
        }, $entries);
    }

    private function time(string $instant, string $zone): string
    {
        return (new DateTimeImmutable($instant))->setTimezone(new DateTimeZone($zone))->format('d-m-Y, H:i T');
    }
}
