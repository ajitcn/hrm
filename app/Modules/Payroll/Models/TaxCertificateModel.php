<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class TaxCertificateModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_tax_certificates';

    public function listFor(array $employee, bool $publishedOnly, int $page): array
    {
        return $this->visible($employee, $publishedOnly)
            ->select('id, country, period_start, period_end, version, state, preparer_id')
            ->orderBy('period_start', 'DESC')->orderBy('version', 'DESC')->get(26, ($page - 1) * 25)->getResultArray();
    }

    public function findFor(array $employee, int $id, bool $publishedOnly = false): ?array
    {
        return $this->visible($employee, $publishedOnly)->where('id', $id)->get()->getRowArray();
    }

    public function publishedSince(array $employee, string $since): int
    {
        return $this->visible($employee, true)->where('reviewed_at >=', $since)->countAllResults();
    }

    public function latest(array $employee, string $country, string $start, string $end): ?array
    {
        return $this->visible($employee, false)->select('version, state')
            ->where(['country' => $country, 'period_start' => $start, 'period_end' => $end])
            ->orderBy('version', 'DESC')->get(1)->getRowArray();
    }

    public function add(array $employee, array $data): int
    {
        $this->db->table($this->table)->insert([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'], 'employee_id' => $employee['id'],
        ] + $data);
        return (int) $this->db->insertID();
    }

    public function decide(array $employee, int $id, array $data): bool
    {
        $this->visible($employee, false)->where(['id' => $id, 'state' => 'pending'])->update($data);
        return $this->db->affectedRows() === 1;
    }

    private function visible(array $employee, bool $publishedOnly): BaseBuilder
    {
        $query = $this->inOrganization($employee)->where('employee_id', $employee['id']);
        return $publishedOnly ? $query->where('state', 'published') : $query;
    }
}
