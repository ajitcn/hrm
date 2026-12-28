<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\ConnectionInterface;
use CodeIgniter\Validation\ValidationInterface;

final class EmployeeDocumentModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_documents';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'actor_id', 'created_at', 'name', 'mime', 'contents', 'archived_at',
        'category_id', 'expires_on', 'encrypted', 'employee_visible', 'retention_review_on', 'legal_hold',
    ];
    private string $owner = 'employee_id';

    public function __construct(?ConnectionInterface $db = null, ?ValidationInterface $validation = null, bool $onboarding = false)
    {
        if ($onboarding) {
            $this->table = 'hr_onboarding_documents';
            $this->owner = 'onboarding_id';
            $this->allowedFields = array_diff($this->allowedFields, ['employee_id']);
            $this->allowedFields[] = 'onboarding_id';
        }
        parent::__construct($db, $validation);
    }

    public function addForEmployee(array $employee, array $values): int
    {
        return (int) $this->insert([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
            $this->owner => $employee['id'],
        ] + $values);
    }

    public function forEmployee(array $employee): array
    {
        return $this->inOrganization($employee)->select('id, name, created_at, archived_at, category_id, expires_on, employee_visible, retention_review_on, legal_hold')
            ->where($this->owner, $employee['id'])->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function updateMetadata(array $employee, int $id, array $metadata): void
    {
        $this->inOrganization($employee)->where([$this->owner => $employee['id'], 'id' => $id, 'archived_at' => null])->update($metadata);
    }

    public function activeExpiryDates(array $employee): array
    {
        $rows = $this->inOrganization($employee)->select('expires_on')
            ->where([$this->owner => $employee['id'], 'archived_at' => null])->get()->getResultArray();
        return array_column($rows, 'expires_on');
    }

    public function expiryCandidates(array $scope, string $through, ?array $branches = null): array
    {
        $query = $this->inBranches($this->queueCandidates($scope), $branches, 'e.branch_id')
            ->select("{$this->table}.expires_on")
            ->where(["{$this->table}.archived_at" => null, "{$this->table}.expires_on <=" => $through, 'b.archived_at' => null]);
        $query->where($this->owner === 'employee_id' ? ['e.active' => 1] : ['e.employee_id' => null]);

        return $query->orderBy("{$this->table}.expires_on")->get()->getResultArray();
    }

    public function retentionCandidates(array $scope, string $through, ?array $branches = null): array
    {
        $draft = $this->owner === 'onboarding_id';
        $query = $this->inBranches($this->queueCandidates($scope), $branches, 'e.branch_id')
            ->select("{$this->table}.retention_review_on")
            ->where("{$this->table}.retention_review_on <=", $through);
        if ($draft) {
            $query->where('e.employee_id', null);
        }
        return $query->get()->getResultArray();
    }

    private function queueCandidates(array $scope): BaseBuilder
    {
        $ownerTable = $this->owner === 'employee_id' ? 'hr_employees' : 'hr_employee_onboarding';
        return $this->inOrganization($scope)
            ->select("{$this->table}.id, {$this->table}.name, {$this->table}.category_id, {$this->table}.archived_at, {$this->table}.legal_hold, {$this->table}.expires_on AS document_expiry")
            ->select('e.id AS owner_id, e.name AS employee_name, n.number AS employee_number, b.id AS branch_id, b.name AS branch, b.timezone')
            ->join("$ownerTable e", "e.id = {$this->table}.{$this->owner} AND e.tenant_id = {$this->table}.tenant_id AND e.company_id = {$this->table}.company_id")
            ->join('hr_branches b', 'b.id = e.branch_id AND b.tenant_id = e.tenant_id AND b.company_id = e.company_id')
            ->join('hr_employee_numbers n', "n.{$this->owner} = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id", 'left');
    }

    public function downloadable(array $employee, int $id): ?array
    {
        return $this->inOrganization($employee)->where([
            $this->owner => $employee['id'], 'id' => $id, 'archived_at' => null,
        ])->get()->getRowArray();
    }

    public function activeDetails(array $employee, int $id): ?array
    {
        return $this->inOrganization($employee)->select('id, name, category_id, expires_on, legal_hold')
            ->where([$this->owner => $employee['id'], 'id' => $id, 'archived_at' => null])->get()->getRowArray();
    }

    public function shared(array $employee, ?int $id = null): array
    {
        $query = $this->inOrganization($employee)->where([
            'employee_id' => $employee['id'], 'employee_visible' => 1, 'archived_at' => null, 'encrypted' => 1,
        ]);
        if ($id !== null) {
            return $query->where('id', $id)->get()->getRowArray() ?? [];
        }
        return $query->select('id, name, created_at, expires_on')->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function controlRecord(array $employee, int $id): ?array
    {
        return $this->inOrganization($employee)->select('employee_visible, retention_review_on, legal_hold, archived_at, encrypted')
            ->where([$this->owner => $employee['id'], 'id' => $id])->get()->getRowArray();
    }

    public function updateControls(array $employee, int $id, array $controls): void
    {
        $this->inOrganization($employee)->where([$this->owner => $employee['id'], 'id' => $id])->update($controls);
    }

    public function archive(array $employee, int $id, string $time): bool
    {
        $this->inOrganization($employee)->where([
            $this->owner => $employee['id'], 'id' => $id, 'archived_at' => null, 'legal_hold' => 0,
        ])->update(['archived_at' => $time]);
        return $this->db->affectedRows() === 1;
    }

    public function legacyIds(array $scope, int $after): array
    {
        return array_map('intval', array_column($this->inOrganization($scope)->select('id')
            ->where(['encrypted' => 0, 'id >' => $after])->orderBy('id')->get(50)->getResultArray(), 'id'));
    }

    public function legacyCount(array $scope): int
    {
        return $this->inOrganization($scope)->where('encrypted', 0)->countAllResults();
    }

    public function latestEncryptedContents(array $scope): ?string
    {
        return $this->inOrganization($scope)->select('contents')->where('encrypted', 1)
            ->orderBy('id', 'DESC')->get(1)->getRowArray()['contents'] ?? null;
    }

    public function legacyDocument(array $scope, int $id, bool $lock): ?array
    {
        $query = $this->inOrganization($scope)->select(['id', $this->owner, 'mime', 'contents'])->where(['id' => $id, 'encrypted' => 0]);
        if ($lock && $this->db->DBDriver === 'MySQLi') {
            return $this->db->query($query->getCompiledSelect() . ' FOR UPDATE')->getRowArray();
        }
        if ($lock) {
            $this->inOrganization($scope)->where(['id' => $id, 'encrypted' => 0])->set('id', 'id', false)->update();
        }
        return $query->get()->getRowArray();
    }

    public function replaceLegacyContents(array $scope, int $id, string $ciphertext): bool
    {
        $this->inOrganization($scope)->where(['id' => $id, 'encrypted' => 0])->update(['contents' => $ciphertext, 'encrypted' => 1]);
        if ($this->db->affectedRows() !== 1) {
            return false;
        }
        $stored = $this->inOrganization($scope)->select('contents')->where(['id' => $id, 'encrypted' => 1])->get()->getRowArray();

        return hash_equals($ciphertext, $stored['contents'] ?? '');
    }

    public function transferFromOnboarding(array $scope, int $draftId, int $employeeId): int
    {
        $staging = new self($this->db, onboarding: true);
        $key = ['onboarding_id' => $draftId];
        $documents = $this->transferRows($staging->inOrganization($scope)->select('id')->where($key));
        foreach ($documents as $row) {
            $document = $this->transferRows($staging->inOrganization($scope)->where($key + ['id' => $row['id']]))[0];
            unset($document['id'], $document['onboarding_id']);
            $this->addForEmployee($scope + ['id' => $employeeId], $document);
        }
        $staging->inOrganization($scope)->where($key)->delete();
        return count($documents);
    }

    private function transferRows(BaseBuilder $query): array
    {
        // The acceptance transaction may have read an invite before acquiring the draft lock.
        return ($this->db->DBDriver === 'MySQLi'
            ? $this->db->query($query->getCompiledSelect() . ' FOR UPDATE')
            : $query->get())->getResultArray();
    }
}
