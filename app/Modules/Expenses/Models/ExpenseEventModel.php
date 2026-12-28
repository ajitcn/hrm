<?php

namespace App\Modules\Expenses\Models;

use App\Models\OrganizationScopedModel;

final class ExpenseEventModel extends OrganizationScopedModel
{
    protected $table = 'hr_expense_events';

    public function history(array $claim): array
    {
        return $this->inOrganization($claim)->where('claim_id', $claim['id'])->orderBy('revision', 'DESC')->get()->getResultArray();
    }

    public function append(array $event): void
    {
        $this->db->table($this->table)->insert($event);
    }
}
