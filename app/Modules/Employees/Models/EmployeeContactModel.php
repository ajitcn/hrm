<?php

declare(strict_types=1);

namespace App\Modules\Employees\Models;

use CodeIgniter\Model;
use CodeIgniter\Shield\Authentication\Authenticators\Session;

final class EmployeeContactModel extends Model
{
    /** Derive scope only from the signed-in account during a self-service email change. */
    public function linkedRecords(int $actor): array
    {
        return $this->db->table('hr_employees e')->select('e.id, e.tenant_id, e.company_id')
            ->join('hr_companies c', 'c.id = e.company_id AND c.tenant_id = e.tenant_id')
            ->where(['e.user_id' => $actor, 'c.archived_at' => null])
            ->orderBy('e.company_id')->get()->getResultArray();
    }

    /** Only the contact validator may compare across branches. Never return matches to the caller. */
    public function contacts(array $scope, ?int $employeeId, ?int $draftId): iterable
    {
        $employees = $this->db->table('hr_employees e')
            ->select('e.onboarding_profile, i.secret AS email, o.email AS unlinked_email')
            ->join('hr_employee_onboarding o', 'o.employee_id = e.id AND o.tenant_id = e.tenant_id AND o.company_id = e.company_id AND e.user_id IS NULL', 'left')
            ->join(config('Auth')->tables['identities'] . ' i',
                'i.user_id = e.user_id AND i.type = ' . $this->db->escape(Session::ID_TYPE_EMAIL_PASSWORD), 'left')
            ->where(['e.tenant_id' => $scope['tenant_id'], 'e.company_id' => $scope['company_id']]);
        $drafts = $this->db->table('hr_employee_onboarding')
            ->select('onboarding_profile, email')
            ->where(['tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'], 'employee_id' => null]);
        if ($employeeId !== null) {
            $employees->where('e.id !=', $employeeId);
        }
        if ($draftId !== null) {
            $drafts->where('id !=', $draftId);
        }

        foreach ([$employees, $drafts] as $query) {
            // Use current reads even when the transaction read seat limits before the company lock.
            $sql = $query->getCompiledSelect();
            $result = $this->db->query($sql . ($this->db->DBDriver === 'MySQLi' ? ' LOCK IN SHARE MODE' : ''));
            while ($row = $result->getUnbufferedRow('array')) {
                $profile = json_decode($row['onboarding_profile'] ?? '', true);
                yield [$row['email'] ?? $row['unlinked_email'] ?? '', $profile['work_email'] ?? '', $profile['phone'] ?? ''];
            }
            $result->freeResult();
        }
    }
}
