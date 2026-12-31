<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeNumberModel;
use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class ManagerImport
{
    public function __construct(private BaseConnection $db, private ?array $branches)
    {
    }

    public function review(array $scope, array $rows): array
    {
        if (! $rows || count($rows) > EmployeeImport::MAX_ROWS) {
            throw new DomainException('Review 1 to 250 assignments at a time.');
        }
        $numbers = new EmployeeNumberModel($this->db);
        $directory = $visible = [];
        foreach ([false, true] as $draft) {
            foreach ($numbers->reportingRoster($scope, $this->branches, $draft) as $person) {
                $directory[strtoupper($person['number'])][] = $person + compact('draft');
                if (! $draft) {
                    $visible[$person['id']] = $person['name'] . ' · ' . $person['number'];
                }
            }
        }
        // Hidden links participate in cycle checks only. Never render their identities.
        $graph = array_column((new EmployeeModel($this->db))->reportingAssignments($scope), null, 'id');
        [$left, $right] = EmployeeWorkbook::MANAGER_HEADERS;
        $counts = array_count_values(array_map('strtoupper', array_column($rows, $left)));
        $items = [];
        foreach ($rows as $line => $row) {
            $from = strtoupper($row[$left]);
            $to = strtoupper($row[$right]);
            $employee = count($directory[$from] ?? []) === 1 ? $directory[$from][0] : null;
            $manager = count($directory[$to] ?? []) === 1 ? $directory[$to][0] : null;
            $errors = [];
            if (! $employee) {
                $errors[] = 'Column A must match one available employee or draft.';
            } elseif ($counts[$from] > 1) {
                $errors[] = 'Employee Number appears more than once in column A.';
            }
            if ($to === '') {
                $manager = null;
            } elseif (! $manager || $manager['draft']) {
                $errors[] = 'Column B must match an active reporting manager by employee number.';
                $manager = null;
            } elseif ($from === $to) {
                $errors[] = 'Employees cannot report to themselves.';
            }
            if (! $errors && ! $employee['draft']) {
                $graph[$employee['id']]['manager_id'] = $manager['id'] ?? null;
            }
            $previous = (int) ($employee['manager_id'] ?? 0);
            $current = $previous ? ($visible[$previous] ?? 'Assigned') : 'Unassigned';
            $items[$line] = compact('employee', 'manager', 'current', 'errors', 'row');
        }

        $hierarchy = new ReportingLine($graph);
        $changes = [];
        $valid = true;
        foreach ($items as $line => $item) {
            $employee = $item['employee'];
            if (! $item['errors']) {
                $managerId = $item['manager'] ? (int) $item['manager']['id'] : null;
                try {
                    if ($managerId !== null) {
                        $hierarchy->validateManager($employee['draft'] ? null : (int) $employee['id'], $managerId);
                    }
                    if ((int) $employee['manager_id'] !== ($managerId ?? 0)) {
                        // Apply parents first to avoid transient loops when reversing a reporting line.
                        $depth = 0;
                        for ($id = $managerId; $id; $id = $graph[$id]['manager_id']) {
                            ++$depth;
                        }
                        $changes[$line] = compact('employee', 'managerId', 'depth');
                    }
                } catch (DomainException $error) {
                    $items[$line]['errors'][] = $error->getMessage();
                }
            }
            $valid = $valid && ! $items[$line]['errors'];
        }
        uasort($changes, static fn ($a, $b) => $a['depth'] <=> $b['depth']);
        $signature = $valid && $changes ? hash('sha256', serialize([$scope, $items, $changes])) : null;
        return compact('items', 'changes', 'signature', 'valid');
    }

    public function confirm(array $scope, int $actor, array $rows, ?string $signature, string $reason): void
    {
        if ($signature === null || trim($reason) === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Review the assignments and enter a reason of up to 200 characters.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $actor, $rows, $signature, $reason): void {
            (new OrganizationReadModel($this->db))->lock($scope);
            $result = $this->review($scope, $rows);
            if (! hash_equals($signature, $result['signature'] ?? '')) {
                throw new DomainException('Assignments changed. Review the current list before confirming.');
            }
            $assignments = new ReportingManagerAssignment($this->db, $this->branches);
            $drafts = new EmployeeOnboardingModel($this->db);
            foreach ($result['changes'] as $change) {
                $employee = $change['employee'];
                $id = (int) $employee['id'];
                $managerId = $change['managerId'];
                if (! $employee['draft']) {
                    if ($managerId === null) {
                        $assignments->remove($scope, $id, $actor, (int) $employee['manager_id'], $reason);
                    } else {
                        $assignments->change($scope, $id, $actor, $managerId, (int) $employee['manager_id'], $reason);
                    }
                    continue;
                }
                $draft = $drafts->lockPending($scope, $id);
                if ($draft['branch_id'] != $employee['branch_id'] || $draft['manager_id'] != $employee['manager_id']) {
                    throw new DomainException('A draft changed. Review the assignments again.');
                }
                $drafts->updatePending($scope, $id, $draft['invite_id'] === null ? null : (int) $draft['invite_id'],
                    ['manager_id' => $managerId], true);
                $admin->record($actor, 'employee_onboarding.updated', $id, $scope + ['branch_id' => $draft['branch_id']],
                    ['manager_id' => $draft['manager_id']], ['manager_id' => $managerId, 'reason' => $reason]);
            }
        });
    }
}
