<?php

namespace App\Modules\Platform\Services;

use DateTimeImmutable;
use DateTimeZone;

final class PlatformOverviewPresenter
{
    public function prepare(array $overview): array
    {
        $tenants = site_url('admin/tenants');
        $organizations = site_url('admin/organization');
        $access = site_url('admin/access');
        $pending = $access . '?status=Pending';
        $audit = site_url('admin/audit');

        return [
            'primaryAction' => $overview['tenantCount'] > 0
                ? ['label' => 'Add organization', 'href' => "$organizations#company-form", 'icon' => 'plus']
                : ['label' => 'Add tenant', 'href' => "$tenants#tenant-form", 'icon' => 'plus'],
            'inviteAction' => $overview['organizationCount'] === 0 ? null : [
                'label' => 'Invite organization admin', 'href' => "$access#invite-form", 'icon' => 'mail', 'quiet' => true,
            ],
            'metrics' => [
                $this->metric('Tenants', $overview['tenantCount'], $tenants, 'grid', 'blue'),
                $this->metric('Active organizations', $overview['organizationCount'], $organizations, 'building', 'green'),
                $this->metric('Active admin grants', $overview['grantCount'], $access . '?view=grants&status=Granted', 'key', 'violet'),
                $this->metric('Pending invitations', $overview['pendingCount'], $pending, 'mail', 'amber'),
            ],
            'organizationRows' => array_map(static fn (array $row): array => [
                'name' => $row['name'], 'tenant' => $row['tenant_name'], 'country' => $row['country'],
                'status' => $row['archived_at'] === null ? ['badge' => 'Active', 'tone' => 'success'] : ['badge' => 'Archived', 'tone' => 'neutral'],
                'href' => $organizations . '?' . http_build_query(['kind' => 'company', 'id' => $row['id']]) . '#company-form',
            ], $overview['organizations']),
            'invitationRows' => array_map(fn (array $row): array => [
                'email' => $row['email'], 'organization' => $row['company'],
                'expires' => $this->dateLabel($row['expires_at']),
                'href' => $access . '?' . http_build_query(['status' => 'Pending', 'q' => $row['email']]),
            ], $overview['pendingInvitations']),
            'activity' => array_map(fn (array $row): array => [
                'label' => ucfirst(str_replace(['.', '_'], ' ', $row['action'])),
                'time' => $this->dateLabel($row['occurred_at']),
                'scope' => $row['company_id'] === null ? 'Platform' : 'Organization #' . $row['company_id'],
            ], $overview['events']),
            'allOrganizations' => ['label' => 'View organizations', 'href' => $organizations, 'quiet' => true],
            'allInvitations' => ['label' => 'View pending', 'href' => $pending, 'quiet' => true],
            'auditAction' => ['label' => 'View audit log', 'href' => $audit, 'icon' => 'audit', 'quiet' => true],
        ];
    }

    private function metric(string $label, int $count, string $href, string $icon, string $tone): array
    {
        return compact('label', 'href', 'icon', 'tone') + ['count' => number_format($count)];
    }

    private function dateLabel(string $value): array
    {
        $utc = new DateTimeZone('UTC');
        $date = (new DateTimeImmutable($value, $utc))->setTimezone($utc);
        return ['value' => $date->format(DATE_ATOM), 'label' => $date->format('d-m-Y, H:i') . ' UTC'];
    }
}
