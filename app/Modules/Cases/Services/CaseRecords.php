<?php

namespace App\Modules\Cases\Services;

use App\Modules\Cases\Models\CaseEventModel;
use App\Modules\Cases\Models\CaseEvidenceModel;
use App\Modules\Cases\Models\CaseStaffModel;
use App\Modules\Cases\Models\ConfidentialCaseModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeNumberModel;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class CaseRecords
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function detail(array $scope, int $id, int $actor, string $audience): array
    {
        if (! in_array($audience, ['employee', 'review'], true)) {
            throw new CaseUnavailable();
        }
        return (new Administration($this->db))->write(function () use ($scope, $id, $actor, $audience): array {
            $model = new ConfidentialCaseModel($this->db);
            $case = (new CaseAccess($this->db))->requireCase($model->lock($scope, $id), $actor, $audience);
            $encryption = new EmployeeRecordEncryption();
            $caseText = json_decode($encryption->open($model->payload($case)), true);
            if (! is_array($caseText) || ! isset(CaseWorkflow::CATEGORIES[$caseText['category'] ?? ''])
                || ! is_string($caseText['subject'] ?? null) || ! is_string($caseText['description'] ?? null)) {
                throw new DomainException('The case contents could not be read.');
            }
            $history = (new CaseEventModel($this->db))->history($case, $audience);
            foreach ($history as &$entry) {
                if ($entry['note'] !== null) {
                    $entry['note'] = $encryption->open($entry['note']);
                }
            }
            unset($entry);
            $files = (new CaseEvidenceModel($this->db))->metadata($case);
            $reporter = $audience === 'review'
                ? (new EmployeeModel($this->db))->requireInOrganization($case, (int) $case['employee_id'])['name']
                : null;
            $reporterNumber = $audience === 'review'
                ? ((new EmployeeNumberModel($this->db))->assignedTo([
                    'tenant_id' => $case['tenant_id'], 'company_id' => $case['company_id'], 'employee_id' => $case['employee_id'],
                ])['number'] ?? '')
                : '';
            $caseBranch = $audience === 'review'
                ? (new OrganizationReadModel($this->db))->branchName($case, (int) $case['branch_id'])
                : null;
            $zone = $this->zone($case);
            return compact('case', 'caseText', 'history', 'files', 'reporter', 'reporterNumber', 'caseBranch', 'zone');
        });
    }

    public function routing(array $scope, int $id, int $actor): array
    {
        $access = new CaseAccess($this->db);
        $case = $access->requireCase((new ConfidentialCaseModel($this->db))->metadata($scope, $id), $actor, 'routing');
        $reporter = $access->reporterAccount($case);
        $reviewers = $this->reviewerLabelsByBranch($case);
        $staff = ($reviewers[$case['branch_id']] ?? []) + ($reviewers[0] ?? []);
        $assignee = (int) $case['assignee_id'];
        $reviewer = $assignee === 0 ? 'Unassigned' : ($staff[$assignee] ?? 'Reviewer access unavailable');
        $options = $case['status'] === 'closed' ? [] : array_diff_key($staff, array_fill_keys([$actor, $reporter, $assignee], true));
        $assignmentNotice = null;
        if ($options === [] && $case['status'] !== 'closed') {
            $assignmentNotice = match (true) {
                isset($staff[$actor]) && count($staff) === 1 => 'Your account is the only active reviewer. A different authorized account must assign the case to you, or another reviewer must be granted access.',
                isset($staff[$reporter]) && count($staff) === 1 => 'The only active reviewer submitted this case. Grant review access to another account.',
                isset($staff[$assignee]) && count($staff) === 1 => 'The current reviewer is the only active reviewer. Reassignment requires another reviewer.',
                $staff === [] => 'No active reviewer can review cases in this branch. In Users & access, enable confidential case review on an active HR grant for this branch.',
                default => 'The accounts with review access are already involved in this case. Choose a different routing account or grant review access to another account.',
            };
        }
        $history = (new CaseEventModel($this->db))->history($case, 'routing');
        $zone = $this->zone($case);
        return compact('case', 'reviewer', 'options', 'assignmentNotice', 'history', 'zone');
    }

    public function reviewerLabelsByBranch(array $scope): array
    {
        $options = [];
        foreach ((new CaseStaffModel($this->db))->eligible($scope, 'case_review') as $row) {
            $options[(int) $row['branch_id']][(int) $row['user_id']] = $row['email'] ?? 'Reviewer #' . $row['user_id'];
        }
        return $options;
    }

    private function zone(array $case): string
    {
        return (new OrganizationReadModel($this->db))->branchTimezone($case, (int) $case['branch_id']) ?? 'UTC';
    }
}
