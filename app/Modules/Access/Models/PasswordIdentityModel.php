<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use CodeIgniter\Model;
use CodeIgniter\Shield\Authentication\Authenticators\Session;

final class PasswordIdentityModel extends Model
{
    public function replacePassword(int $userId, string $previous, string $replacement): bool
    {
        // Compare the verified hash in the write so simultaneous changes cannot overwrite each other.
        $updated = $this->db->table(config('Auth')->tables['identities'])
            ->where([
                'user_id' => $userId,
                'type' => Session::ID_TYPE_EMAIL_PASSWORD,
                'secret2' => $previous,
            ])
            ->update(['secret2' => $replacement, 'force_reset' => 0, 'updated_at' => date('Y-m-d H:i:s')]);

        return $updated && $this->db->affectedRows() === 1;
    }
}
