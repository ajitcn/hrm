<?php

namespace App\Modules\Work\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;
use DateTimeImmutable;
use DateTimeZone;

final class WorkTaskModel extends OrganizationScopedModel
{
    public const OPEN = ['assigned', 'in_progress', 'blocked'];
    protected $table = 'hr_work_tasks';

    public function visible(array $scope, ?array $branches = null, ?int $employeeId = null): BaseBuilder
    {
        $tasks = $this->table;
        $query = $this->inOrganization($scope)
            ->join('hr_employees e', "e.id = $tasks.employee_id AND e.tenant_id = $tasks.tenant_id AND e.company_id = $tasks.company_id")
            ->join('hr_branches b', "b.id = $tasks.branch_id AND b.tenant_id = $tasks.tenant_id AND b.company_id = $tasks.company_id")
            ->join('hr_work_projects p', "p.id = $tasks.project_id AND p.tenant_id = $tasks.tenant_id AND p.company_id = $tasks.company_id"
                . " AND p.branch_id = $tasks.branch_id", 'left');
        if ($branches !== null) {
            // Branch transfers never give either branch access to records shared with the other branch alone.
            $query->whereIn("$tasks.branch_id", $branches ?: [0])->whereIn('e.branch_id', $branches ?: [0]);
        }
        if ($employeeId !== null) {
            $query->where("$tasks.employee_id", $employeeId);
        }
        return $query;
    }

    public function displayColumns(BaseBuilder $query): BaseBuilder
    {
        return $query->select('hr_work_tasks.*, e.name AS employee_name, e.user_id AS employee_user_id, e.branch_id AS home_branch_id,'
            . ' e.active AS employee_active, b.name AS branch_name, p.name AS project_name');
    }

    public function completionSubmissions(array $scope, ?array $branches, int $actor, ?int $employeeId = null): BaseBuilder
    {
        $tasks = $this->table;
        $qualified = $this->db->prefixTable($tasks);
        $query = $this->visible($scope, $branches, $employeeId)
            ->join('hr_work_task_updates submitted', "submitted.task_id = $tasks.id AND submitted.tenant_id = $tasks.tenant_id"
                . " AND submitted.company_id = $tasks.company_id")
            ->where('submitted.revision', static function (BaseBuilder $query) use ($qualified): BaseBuilder {
                return $query->from('hr_work_task_updates event')->selectMax('event.revision')
                    ->where("event.task_id = $qualified.id", null, false)
                    ->where("event.tenant_id = $qualified.tenant_id", null, false)
                    ->where("event.company_id = $qualified.company_id", null, false)
                    ->where(['event.kind' => 'progress', 'event.status' => 'completed']);
            });
        if ($employeeId === null) {
            $query->where(["$tasks.status" => 'completed', 'e.user_id !=' => $actor]);
        }
        return $query;
    }

    public function findVisible(array $scope, int $id, ?array $branches = null, ?int $employeeId = null, bool $lock = false): ?array
    {
        $query = $this->displayColumns($this->visible($scope, $branches, $employeeId))->where('hr_work_tasks.id', $id)->limit(1);
        return ($lock && $this->db->DBDriver === 'MySQLi'
            ? $this->db->query($query->getCompiledSelect() . ' FOR UPDATE') : $query->get())->getRowArray();
    }

    public function assignees(array $scope, ?array $branches, int $actor): array
    {
        $query = $this->db->table('hr_employees e')->select('e.id, e.name, e.branch_id, b.name AS branch_name')
            ->join('hr_branches b', 'b.id = e.branch_id AND b.tenant_id = e.tenant_id AND b.company_id = e.company_id')
            ->where([
                'e.tenant_id' => $scope['tenant_id'], 'e.company_id' => $scope['company_id'], 'e.active' => 1,
                'b.archived_at' => null,
            ])->groupStart()->where('e.user_id !=', $actor)->orWhere('e.user_id', null)->groupEnd();
        if ($branches !== null) {
            $query->whereIn('e.branch_id', $branches ?: [0]);
        }
        return $query->orderBy('b.name')->orderBy('e.name')->get()->getResultArray();
    }

    public function byRequest(array $scope, int $actor, string $key): ?array
    {
        return $this->inOrganization($scope)->where(['assigned_by' => $actor, 'request_key' => $key])->get(1)->getRowArray();
    }

    public function addTask(array $values): int
    {
        $this->db->table($this->table)->insert($values);
        return (int) $this->db->insertID();
    }

    public function revise(array $scope, array $task, array $values): bool
    {
        $this->inOrganization($scope)->where([
            'id' => $task['id'], 'employee_id' => $task['employee_id'], 'revision' => $task['revision'],
        ])->update($values);
        return $this->db->affectedRows() === 1;
    }

    public function dueOn(array $scope, array $branches, string $day): array
    {
        return $this->displayColumns($this->visible($scope, $branches))
            ->where(['hr_work_tasks.due_on' => $day, 'hr_work_tasks.status !=' => 'cancelled', 'e.active' => 1])
            ->orderBy('e.name')->orderBy('hr_work_tasks.title')->get()->getResultArray();
    }

    public function queue(array $scope, ?array $branches, ?int $employeeId, array $filters, int $page, DateTimeImmutable $now): array
    {
        $tasks = $this->table;
        $query = $this->visible($scope, $branches, $employeeId);
        if ($filters['q'] !== '') {
            $query->groupStart()->like("$tasks.title", $filters['q'])
                ->orLike('e.name', $filters['q'])->orLike('b.name', $filters['q'])->orLike('p.name', $filters['q'])->groupEnd();
        }
        $status = $filters['status'];
        if (isset($filters['states'][$status])) {
            $query->whereIn("$tasks.status", $filters['states'][$status]);
        }
        $operator = match ($status) {
            'Overdue' => '<',
            'Due today' => '=',
            'Upcoming' => '>',
            default => null,
        };
        if ($operator !== null) {
            $query->whereIn("$tasks.status", self::OPEN);
            $zones = array_column((clone $query)->select("$tasks.timezone")->distinct()->get(reset: false)->getResultArray(), 'timezone');
            if ($zones === []) {
                return ['rows' => [], 'total' => 0, 'more' => false];
            }
            $query->groupStart();
            foreach ($zones as $zone) {
                $date = $now->setTimezone(new DateTimeZone($zone))->format('Y-m-d');
                $query->orGroupStart()->where("$tasks.timezone", $zone)->where("$tasks.due_on $operator", $date)->groupEnd();
            }
            $query->groupEnd();
        }
        $total = $query->countAllResults(false);
        $limit = 30;
        $state = $this->db->protectIdentifiers("$tasks.status");
        $rows = $this->displayColumns($query)
            ->orderBy("CASE WHEN $state IN ('assigned', 'in_progress', 'blocked') THEN 0 ELSE 1 END", '', false)
            ->orderBy("$tasks.due_on")->orderBy("$tasks.id", 'DESC')->get($limit, ($page - 1) * $limit)->getResultArray();
        return ['rows' => $rows, 'total' => $total, 'more' => $page * $limit < $total];
    }
}
