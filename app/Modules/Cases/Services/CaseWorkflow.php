<?php

namespace App\Modules\Cases\Services;

use App\Libraries\PrivatePdf;
use App\Modules\Cases\Models\CaseEventModel;
use App\Modules\Cases\Models\CaseEvidenceModel;
use App\Modules\Cases\Models\CaseStaffModel;
use App\Modules\Cases\Models\ConfidentialCaseModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class CaseWorkflow
{
    public const CATEGORIES = [
        'conduct' => 'Workplace conduct', 'conditions' => 'Working conditions', 'policy' => 'HR policy',
        'pay' => 'Pay and benefits', 'other' => 'Other concern',
    ];
    public const STATUSES = [
        'submitted' => 'Submitted', 'in_review' => 'In review', 'awaiting_employee' => 'Awaiting employee',
        'resolved' => 'Resolved', 'closed' => 'Closed',
    ];

    private ConfidentialCaseModel $cases;
    private CaseAccess $access;
    private EmployeeRecordEncryption $encryption;

    public function __construct(private BaseConnection $db)
    {
        $this->cases = new ConfidentialCaseModel($db);
        $this->access = new CaseAccess($db);
        $this->encryption = new EmployeeRecordEncryption();
    }

    public function submit(int $actor, string $key, string $category, string $subject, string $description): int
    {
        if (! preg_match('/\A[a-f0-9]{32}\z/', $key) || ! isset(self::CATEGORIES[$category])
            || $subject === '' || mb_strlen($subject) > 120 || $description === '' || mb_strlen($description) > 4000) {
            throw new DomainException('Choose a category and enter a subject and description within the form limits.');
        }
        $text = json_encode(compact('category', 'subject', 'description'), JSON_THROW_ON_ERROR);
        $employees = new EmployeeModel($this->db);
        $employee = $employees->activeForAccount($actor) ?? throw new CaseUnavailable();
        return (new Administration($this->db))->write(function () use ($employees, $employee, $actor, $key, $text): int {
            $employees->lockForChange($employee, (int) $employee['id']);
            $employee = $employees->activeForAccount($actor) ?? throw new CaseUnavailable();
            $existing = $this->cases->previousSubmission($employee, $key);
            if ($existing !== null) {
                if ($this->encryption->open($existing['payload']) === $text) {
                    return (int) $existing['id'];
                }
                throw new DomainException('Reload the submission form before filing a different case.');
            }
            $now = Administration::now();
            $data = [
                'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
                'employee_id' => $employee['id'], 'branch_id' => $employee['branch_id'],
                'review_mode' => ConfidentialCaseModel::REVIEW_SHARED,
                'payload' => $this->encryption->seal($text), 'request_key' => $key, 'submitted_at' => $now, 'updated_at' => $now,
            ];
            $id = (int) $this->cases->insert($data);
            $case = $data + ['id' => $id, 'status' => null, 'assignee_id' => null];
            $this->event($case, $actor, 'submitted', ['status' => 'submitted'], shared: true);
            return $id;
        });
    }

    public function route(array $scope, int $id, int $actor, int $revision, int $reviewer, string $reason): void
    {
        $this->requireNote($reason, 500);
        (new Administration($this->db))->write(function () use ($scope, $id, $actor, $revision, $reviewer, $reason): void {
            $case = $this->lockedCase($scope, $id, $actor, 'routing', $revision);
            if ($reviewer === $actor || $reviewer === (int) $case['assignee_id'] || $reviewer === $this->access->reporterAccount($case)
                || (new CaseStaffModel($this->db))->eligible($case, 'case_review', $reviewer) === []) {
                throw new DomainException('Choose a different authorized reviewer for this branch. The reporter and the person routing the case cannot be assigned.');
            }
            $changes = ['assignee_id' => $reviewer, 'status' => $case['status'] === 'submitted' ? 'in_review' : $case['status']];
            $this->cases->revise($case, $changes + ['updated_at' => Administration::now()]);
            $this->event($case, $actor, 'routed', $changes, $reason);
        });
    }

    public function transition(array $scope, int $id, int $actor, string $audience, int $revision, string $action, string $note): void
    {
        $this->requireNote($note, 2000);
        (new Administration($this->db))->write(function () use ($scope, $id, $actor, $audience, $revision, $action, $note): void {
            $case = $this->lockedCase($scope, $id, $actor, $audience, $revision);
            $status = $case['status'];
            $canReviewNow = $status === 'in_review'
                || ($status === 'submitted' && $case['review_mode'] === ConfidentialCaseModel::REVIEW_SHARED);
            $next = match (true) {
                $audience === 'employee' && $action === 'respond' => $status === 'submitted' ? 'submitted' : 'in_review',
                $audience === 'review' && $action === 'request_info' && $canReviewNow => 'awaiting_employee',
                $audience === 'review' && $action === 'resolve' && ($canReviewNow || $status === 'awaiting_employee') => 'resolved',
                $audience === 'review' && $action === 'close' && $status === 'resolved' => 'closed',
                default => throw new DomainException('That action is unavailable for the current case status.'),
            };
            $changes = ['status' => $next];
            $this->cases->revise($case, $changes + ['updated_at' => Administration::now()]);
            $this->event($case, $actor, $action, $changes, $note, shared: true);
        });
    }

    public function attach(array $scope, int $id, int $actor, string $audience, int $revision, string $pdf): void
    {
        $this->contentAudience($audience);
        $this->access->requireCase($this->cases->metadata($scope, $id), $actor, $audience);
        $protected = (new PrivatePdf())->protect($pdf);
        (new Administration($this->db))->write(function () use ($scope, $id, $actor, $audience, $revision, $protected): void {
            $case = $this->lockedCase($scope, $id, $actor, $audience, $revision);
            $now = Administration::now();
            $file = (new CaseEvidenceModel($this->db))->add($case, [
                'uploaded_by' => $actor, 'uploaded_at' => $now, 'contents' => $protected,
            ]);
            $this->cases->revise($case, ['updated_at' => $now]);
            $this->event($case, $actor, 'evidence_added', [], shared: true, file: $file);
        });
    }

    public function download(array $scope, int $id, int $actor, string $audience, int $file): string
    {
        $this->contentAudience($audience);
        return (new Administration($this->db))->write(function () use ($scope, $id, $actor, $audience, $file): string {
            $case = $this->access->requireCase($this->cases->lock($scope, $id), $actor, $audience);
            $cipher = (new CaseEvidenceModel($this->db))->contents($case, $file) ?? throw new CaseUnavailable();
            $pdf = (new PrivatePdf())->contents($cipher);
            $this->event($case, $actor, 'evidence_downloaded', [], file: $file);
            return $pdf;
        });
    }

    private function lockedCase(array $scope, int $id, int $actor, string $audience, int $revision): array
    {
        $case = $this->access->requireCase($this->cases->lock($scope, $id), $actor, $audience);
        if ($case['status'] === 'closed' || (int) $case['revision'] !== $revision) {
            throw new DomainException('This case is closed or has changed. Reload it before submitting an update.');
        }
        return $case;
    }

    private function event(array $case, int $actor, string $kind, array $after, ?string $note = null, bool $shared = false, ?int $file = null): void
    {
        // Keep notes, case contents and file data out of organization and platform audit streams.
        (new CaseEventModel($this->db))->append($case, [
            'actor_id' => $actor, 'occurred_at' => Administration::now(), 'kind' => $kind, 'shared' => (int) $shared,
            'previous_status' => $case['status'], 'next_status' => $after['status'] ?? $case['status'],
            'previous_assignee' => $case['assignee_id'], 'next_assignee' => $after['assignee_id'] ?? $case['assignee_id'],
            'evidence_id' => $file, 'note' => $note === null ? null : $this->encryption->seal($note),
        ]);
    }

    private function requireNote(string $note, int $maximum): void
    {
        if ($note === '' || mb_strlen($note) > $maximum) {
            throw new DomainException("Enter a note of up to $maximum characters.");
        }
    }

    private function contentAudience(string $audience): void
    {
        if (! in_array($audience, ['employee', 'review'], true)) {
            throw new CaseUnavailable();
        }
    }
}
