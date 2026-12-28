<?php

namespace App\Modules\Platform\Models;

use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;

/** Platform-level reads are limited to organization administration and its audit events. */
final class PlatformReadModel extends Model
{
    public function overview(): array
    {
        $db = $this->db;
        $pending = $db->newQuery()->fromSubquery($this->administratorInvitations(), 'administrator_invites')
            ->where('status', 'Pending');
        return [
            'tenantCount' => $db->table('hr_tenants')->countAllResults(),
            'organizationCount' => $db->table('hr_companies')->where('archived_at', null)->countAllResults(),
            'grantCount' => $db->newQuery()->fromSubquery($this->administratorGrants(), 'administrator_grants')
                ->where('status', 'Granted')->countAllResults(),
            'pendingCount' => $pending->countAllResults(false),
            'pendingInvitations' => $pending->orderBy('expires_at')->orderBy('id')->get(5)->getResultArray(),
            'organizations' => $db->table('hr_companies c')->select('c.id, c.name, c.country, c.archived_at, t.name AS tenant_name')
                ->join('hr_tenants t', 't.id = c.tenant_id')->orderBy('c.id', 'DESC')->get(5)->getResultArray(),
            'events' => $this->platformEvents()->select('action, occurred_at, company_id')->orderBy('id', 'DESC')->get(6)->getResultArray(),
        ];
    }

    public function organization(mixed $kind, ?int $id): array
    {
        $db = $this->db;
        $company = $kind === 'company' && $id !== null
            ? $db->table('hr_companies')->where('id', $id)->get()->getRowArray()
            : null;

        return [
            'tenants' => $this->tenants(),
            'companies' => $db->table('hr_companies c')->select('c.*, t.name AS tenant_name')
                ->join('hr_tenants t', 't.id = c.tenant_id')->orderBy('c.name')->get()->getResultArray(),
            'company' => $company,
        ];
    }

    public function tenants(): array
    {
        return $this->db->table('hr_tenants')->orderBy('name')->get()->getResultArray();
    }

    public function activeCompanies(): array
    {
        return $this->db->table('hr_companies')->select('id, name')->where('archived_at', null)
            ->orderBy('name')->orderBy('id')->get()->getResultArray();
    }

    public function access(string $view, array $filters, int $page, int $pageSize): array
    {
        $source = $view === 'grants' ? $this->administratorGrants() : $this->administratorInvitations();
        $query = $this->db->newQuery()->fromSubquery($source, 'administrator_access');
        if ($filters['q'] !== '') {
            $query->groupStart()->like('email', $filters['q'], 'both', null, true)
                ->orLike('company', $filters['q'], 'both', null, true)
                ->orLike('branch', $filters['q'], 'both', null, true)->groupEnd();
        }
        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        return $query->orderBy('id', 'DESC')->get($pageSize + 1, ($page - 1) * $pageSize)->getResultArray();
    }

    private function administratorInvitations(): BaseBuilder
    {
        $now = $this->db->escape(Administration::now());
        return $this->db->table('hr_invites i')->select('i.id, i.email, i.expires_at, c.name AS company, b.name AS branch')
            ->select("CASE WHEN i.revoked_at IS NOT NULL THEN 'Revoked'
                WHEN i.accepted_at IS NOT NULL THEN 'Accepted'
                WHEN i.expires_at <= $now THEN 'Expired'
                WHEN c.archived_at IS NOT NULL OR b.archived_at IS NOT NULL THEN 'Suspended'
                ELSE 'Pending' END AS status", false)
            ->join('hr_companies c', 'c.id = i.company_id AND c.tenant_id = i.tenant_id')
            ->join('hr_branches b', 'b.id = i.branch_id AND b.company_id = i.company_id AND b.tenant_id = i.tenant_id', 'left')
            ->where('i.role', 'org_admin');
    }

    private function administratorGrants(): BaseBuilder
    {
        $identities = config('Auth')->tables['identities'];
        return $this->db->table('hr_access_grants g')->select('g.id, g.user_id, ai.secret AS email, c.name AS company, b.name AS branch')
            ->select("CASE WHEN g.revoked_at IS NOT NULL THEN 'Revoked'
                WHEN c.archived_at IS NOT NULL OR b.archived_at IS NOT NULL THEN 'Suspended'
                ELSE 'Granted' END AS status", false)
            ->join('hr_companies c', 'c.id = g.company_id AND c.tenant_id = g.tenant_id')
            ->join('hr_branches b', 'b.id = g.branch_id AND b.company_id = g.company_id AND b.tenant_id = g.tenant_id', 'left')
            ->join("$identities ai", "ai.user_id = g.user_id AND ai.type = 'email_password'", 'left')
            ->where('g.role', 'org_admin');
    }

    public function audit(int $page, array $filters = []): array
    {
        $query = $this->platformEvents();
        if (isset($filters['q'])) {
            foreach (preg_split('/\s+/u', $filters['q'], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                $query->like('action', $word, 'both', null, true);
            }
        }
        if (isset($filters['from'])) {
            $query->where('occurred_at >=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->where('occurred_at <=', $filters['to'] . 'T23:59:59Z');
        }

        $events = $query->orderBy('id', 'DESC')->get(26, ($page - 1) * 25)->getResultArray();
        return ['page' => $page, 'more' => count($events) > 25, 'events' => array_slice($events, 0, 25)];
    }

    private function platformEvents()
    {
        $db = $this->db;
        $invites = $db->table('hr_invites')->select('id')->where('role', 'org_admin');
        $grants = $db->table('hr_access_grants')->select('id')->where('role', 'org_admin');
        return $db->table('hr_admin_audit')
            ->groupStart()->like('action', 'platform.', 'after')
            ->orLike('action', 'tenant.', 'after')->orLike('action', 'company.', 'after')
            ->orGroupStart()->like('action', 'invite.', 'after')->whereIn('subject_id', $invites)->groupEnd()
            ->orGroupStart()->where('action', 'grant.revoked')->whereIn('subject_id', $grants)->groupEnd()
            ->groupEnd();
    }
}
