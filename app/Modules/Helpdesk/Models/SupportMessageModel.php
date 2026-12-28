<?php

namespace App\Modules\Helpdesk\Models;

use App\Models\OrganizationScopedModel;

final class SupportMessageModel extends OrganizationScopedModel
{
    protected $table = 'hr_support_messages';

    public function history(array $ticket): array
    {
        return $this->inOrganization($ticket)->where('ticket_id', $ticket['id'])->orderBy('revision', 'DESC')->get()->getResultArray();
    }

    public function firstMessage(array $ticket): ?array
    {
        return $this->inOrganization($ticket)->where(['ticket_id' => $ticket['id'], 'revision' => 1])->get()->getRowArray();
    }

    public function add(array $message): void
    {
        $this->db->table($this->table)->insert($message);
    }
}
