<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use CodeIgniter\Shield\Models\RememberModel;

final class MonthlyLoginModel extends RememberModel
{
    /** Only the first request presenting the current validator can restore a session. */
    public function rotate(object $token, string $replacement): bool
    {
        $this->db->table($this->table)->where([
            'id' => $token->id,
            'user_id' => $token->user_id,
            'hashedValidator' => $token->hashedValidator,
            'expires' => $token->expires,
        ])->update(['hashedValidator' => $replacement, 'updated_at' => gmdate('Y-m-d H:i:s')]);

        return $this->db->affectedRows() === 1;
    }
}
