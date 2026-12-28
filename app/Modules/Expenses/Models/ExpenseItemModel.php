<?php

namespace App\Modules\Expenses\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class ExpenseItemModel extends OrganizationScopedModel
{
    protected $table = 'hr_expense_items';

    public function lines(array $claim): array
    {
        return $this->items($claim)->select('id, spent_on, category, description, amount_minor')
            ->select('CASE WHEN receipt IS NULL THEN 0 ELSE 1 END AS has_receipt', false)
            ->orderBy('id')->get()->getResultArray();
    }

    public function item(array $claim, int $id): ?array
    {
        return $this->items($claim)->where('id', $id)->get()->getRowArray();
    }

    public function add(array $item): int
    {
        $this->db->table($this->table)->insert($item);
        return (int) $this->db->insertID();
    }

    public function remove(array $claim, int $id, int $revision): bool
    {
        $this->items($claim)->where('id', $id)->update(['removed_revision' => $revision]);
        return $this->db->affectedRows() === 1;
    }

    private function items(array $claim): BaseBuilder
    {
        return $this->inOrganization($claim)->where(['claim_id' => $claim['id'], 'removed_revision' => null]);
    }
}
