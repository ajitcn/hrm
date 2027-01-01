<?php

declare(strict_types=1);

namespace App\Modules\Access\Models;

use CodeIgniter\Model;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use DomainException;

final class PasswordIdentityModel extends Model
{
    public function email(int $userId): string
    {
        $rows = $this->db->table(config('Auth')->tables['identities'])->select('secret')
            ->where(['user_id' => $userId, 'type' => Session::ID_TYPE_EMAIL_PASSWORD])->get(2)->getResultArray();
        if (count($rows) !== 1 || empty($rows[0]['secret'])) {
            throw new DomainException('A single linked sign-in email is required. Check the employee account.');
        }
        return $rows[0]['secret'];
    }

    public function replaceEmployeeEmail(array $employee, string $previous, string $email, int $actor, bool $companyWide): void
    {
        if ($actor < 1 || $actor !== (int) auth()->id()) {
            throw new DomainException('Sign in again before changing an employee login.');
        }
        $userId = (int) $employee['user_id'];
        $tables = config('Auth')->tables;
        $isAdmin = (new OrganizationGrantModel($this->db))->isOrganizationAdmin($employee, $actor);
        $this->requireLocalLogin($employee, $userId);
        if ($this->db->table($tables['groups_users'])->where(['user_id' => $userId, 'group' => 'superadmin'])->countAllResults()
            || $this->db->table('hr_access_grants')->where([
                'user_id' => $userId, 'company_id' => $employee['company_id'], 'tenant_id' => $employee['tenant_id'],
                'role' => 'org_admin', 'revoked_at' => null,
            ])->countAllResults()) {
            throw new DomainException('Administrator login protected. The account owner must use Account → Change email.');
        }

        // An organization administrator covers HR grants in every branch and company-wide HR.
        if (! $isAdmin && ! $companyWide && $this->db->table('hr_access_grants')->where([
            'user_id' => $userId, 'company_id' => $employee['company_id'], 'tenant_id' => $employee['tenant_id'],
            'revoked_at' => null,
        ])->groupStart()->where('branch_id', null)->orWhere('branch_id !=', $employee['branch_id'])
            ->orWhere('role !=', 'employee')->groupEnd()->countAllResults()) {
            throw new DomainException('Ask an Organization Admin to change this employee’s work and sign-in email.');
        }
        $this->replaceEmail($userId, $previous, $email);
    }

    private function requireLocalLogin(array $employee, int $userId): void
    {
        // A global Shield identity cannot be changed on behalf of another organization.
        $otherRecord = $this->db->table('hr_employees')->where('user_id', $userId)
            ->where('id !=', $employee['id'])->countAllResults();
        $outsideGrant = $this->db->table('hr_access_grants')->where(['user_id' => $userId, 'revoked_at' => null])
            ->groupStart()->where('tenant_id !=', $employee['tenant_id'])
            ->orWhere('company_id !=', $employee['company_id'])->groupEnd()->countAllResults();
        if ($otherRecord || $outsideGrant) {
            throw new DomainException('This login is shared across records or organizations. The account owner must use Account → Change email.');
        }
    }

    public function replaceOwnEmail(int $actor, string $previous, string $email, string $verifiedHash): void
    {
        if ($actor < 1 || (int) auth()->id() !== $actor || $verifiedHash === '') {
            throw new DomainException('Sign in again to change your email.');
        }
        $this->replaceEmail($actor, $previous, $email, $verifiedHash);
    }

    private function replaceEmail(int $userId, string $previous, string $email, ?string $verifiedHash = null): void
    {
        $tables = config('Auth')->tables;
        if ($this->db->table($tables['identities'])->where('type', Session::ID_TYPE_EMAIL_PASSWORD)
            ->where('LOWER(secret)', strtolower($email))->countAllResults()) {
            throw new DomainException('This email is unavailable. Choose a different sign-in email.');
        }
        $identity = $this->db->table($tables['identities'])
            ->where(['user_id' => $userId, 'type' => Session::ID_TYPE_EMAIL_PASSWORD, 'secret' => $previous]);
        if ($verifiedHash !== null) {
            $identity->where('secret2', $verifiedHash);
        }
        $identity->update(['secret' => $email, 'updated_at' => gmdate('Y-m-d H:i:s')]);
        if ($this->db->affectedRows() !== 1) {
            throw new DomainException('The login changed. Reload the employee record and try again.');
        }
        $this->db->table($tables['remember_tokens'])->where('user_id', $userId)->delete();
    }

    public function replacePassword(int $userId, string $previous, string $replacement, ?string $verifiedEmail = null): bool
    {
        // Compare the verified hash in the write so simultaneous changes cannot overwrite each other.
        $identity = $this->db->table(config('Auth')->tables['identities'])
            ->where([
                'user_id' => $userId,
                'type' => Session::ID_TYPE_EMAIL_PASSWORD,
                'secret2' => $previous,
            ]);
        if ($verifiedEmail !== null) {
            $identity->where('secret', $verifiedEmail);
        }
        $updated = $identity->update(['secret2' => $replacement, 'force_reset' => 0, 'updated_at' => gmdate('Y-m-d H:i:s')]);

        if (! $updated || $this->db->affectedRows() !== 1) {
            return false;
        }
        $this->db->table(config('Auth')->tables['remember_tokens'])->where('user_id', $userId)->delete();
        return true;
    }
}
