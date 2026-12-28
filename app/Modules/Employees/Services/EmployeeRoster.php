<?php

namespace App\Modules\Employees\Services;

use App\Libraries\RecordQuery;
use App\Modules\Organizations\Models\OrganizationReadModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class EmployeeRoster
{
    private const SCOPES = ['organization' => 'Organization-wide', 'branches' => 'Branch-specific'];

    public function __construct(private BaseConnection $db)
    {
    }

    public function accessHolders(array $scope, array $query, string $timezone): array
    {
        $read = new OrganizationReadModel($this->db);
        $showRevoked = ($query['view'] ?? null) === 'revoked';
        $zone = new DateTimeZone($timezone);
        $branches = [];
        foreach ($read->branches($scope) as $record) {
            if ($record['archived_at'] === null || $showRevoked) {
                $branches[$record['id']] = $record['name'] . ($record['archived_at'] === null ? '' : ' (archived)');
            }
        }
        $roles = EmployeeAccessGrant::roleLabels($read, $scope);
        $scopeOptions = self::SCOPES + $branches;
        $search = RecordQuery::search($query['q'] ?? null);
        $branch = is_string($query['branch'] ?? null) && isset($scopeOptions[$query['branch']]) ? $query['branch'] : '';
        $selectedRole = is_string($query['role'] ?? null) && isset($roles[$query['role']]) ? $query['role'] : '';
        $base = 'organization/' . $scope['company_id'];
        $path = self::accessHoldersPath((int) $scope['company_id']);
        $usersUrl = site_url("$base/users");
        $rows = $editors = [];
        $counts = ['organization' => 0, 'branches' => 0];
        $total = 0;
        foreach ($read->employeeGrants($scope, $showRevoked) as $grant) {
            if (! $showRevoked && ! isset($roles[$grant['role']])) {
                continue;
            }
            $total++;
            $email = $grant['email'] ?? '';
            $number = $grant['employee_number'] ?? '';
            if (($selectedRole !== '' && $selectedRole !== $grant['role'])
                || ($search !== '' && mb_stripos($grant['employee_name'] . ' ' . $number . ' ' . $email, $search) === false)) {
                continue;
            }

            $granularity = $grant['branch_id'] === null ? 'organization' : 'branches';
            $counts[$granularity]++;
            if ($branch !== '' && $branch !== $granularity && $branch !== (string) $grant['branch_id']) {
                continue;
            }
            $roleLabel = $roles[$grant['role']] ?? 'Unavailable role';
            $scopeLabel = $grant['grant_branch'] ?? ($grant['branch_id'] === null ? 'Entire organization' : 'Unavailable branch');
            $block = $showRevoked ? EmployeeAccessGrant::restorationBlock($grant, $roles) : null;
            $actions = [];
            if ($grant['role'] !== 'org_admin' && $block === null) {
                $editorBase = 'employee-grant-' . $grant['id'];
                $editor = [
                    'formPath' => "$path/{$grant['id']}",
                    'name' => $grant['employee_name'],
                    'role' => $roleLabel,
                    'scope' => $scopeLabel,
                    'employeeAccess' => $grant['role'] === 'employee',
                    'caseReview' => $grant['role'] === 'hr',
                    'fields' => [
                        'expected_granted_at' => $grant['granted_at'],
                        'return_q' => $search, 'return_role' => $selectedRole, 'return_branch' => $branch,
                    ],
                ];
                if ($showRevoked) {
                    $editor['fields'] += ['expected_revoked_at' => $grant['revoked_at'], 'return_view' => 'revoked'];
                    $actions[] = [
                        'label' => 'Restore access', 'ariaLabel' => 'Restore access for ' . $grant['employee_name'],
                        'href' => "#$editorBase-restore", 'icon' => 'restore', 'editor' => true, 'tone' => 'success',
                        'quiet' => true, 'compact' => true,
                    ];
                    $editors[] = $editor + ['id' => "$editorBase-restore", 'operation' => 'restore', 'label' => 'Restore access'];
                } else {
                    $options = EmployeeAccessGrant::replacementRoles($grant, $roles);
                    if ($options !== []) {
                        $actions[] = ['label' => 'Change role', 'href' => "#$editorBase-change", 'icon' => 'edit', 'editor' => true];
                        $editors[] = $editor + ['id' => "$editorBase-change", 'operation' => 'change_role', 'label' => 'Change role', 'options' => $options];
                    }
                    $actions[] = ['label' => 'Revoke access', 'href' => "#$editorBase-revoke", 'icon' => 'exit', 'editor' => true, 'tone' => 'danger'];
                    $editors[] = $editor + ['id' => "$editorBase-revoke", 'operation' => 'revoke', 'label' => 'Revoke access'];
                }
            }

            $cells = [
                $email !== '' ? $email : 'Not recorded',
                ['badge' => $roleLabel, 'tone' => $grant['role'] === 'employee' ? 'neutral' : 'info'],
                ['badge' => $scopeLabel, 'tone' => $granularity === 'organization' ? 'info' : 'success'],
            ];
            if ($showRevoked) {
                $revokedAt = (new DateTimeImmutable($grant['revoked_at']))->setTimezone($zone);
                $dateCell = ['date' => $revokedAt->format(DATE_ATOM), 'dateLabel' => $revokedAt->format('Y-m-d')];
                if ($block !== null) {
                    $dateCell += ['statusLabel' => $block, 'statusTone' => 'neutral'];
                }
                $cells[] = $dateCell;
            }
            $rows[] = [
                'name' => $grant['employee_name'],
                'subtitle' => $number,
                'profileUrl' => site_url($base . '/employees/' . $grant['employee_id'] . '/employment'),
                'actions' => $actions,
                'forceActionMenu' => ! $showRevoked,
                'cells' => $cells,
            ];
        }

        $filters = array_filter(['q' => $search, 'role' => $selectedRole, 'branch' => $branch], static fn (string $value): bool => $value !== '');
        $activeFilterCount = count($filters);
        $viewFilters = $showRevoked ? ['view' => 'revoked'] : [];
        $activeUrl = $this->listUrl($path, $filters);
        $revokedUrl = $this->listUrl($path, ['view' => 'revoked'] + $filters);
        $resetUrl = $this->listUrl($path, $viewFilters);
        $scopeLinks = [];
        foreach (['' => 'All grants'] + self::SCOPES as $key => $label) {
            $params = array_diff_key($filters, ['branch' => true]);
            if ($key !== '') {
                $params['branch'] = $key;
            }
            $scopeLinks[] = [
                'label' => $label,
                'url' => $this->listUrl($path, $viewFilters + $params),
                'active' => $branch === $key,
                'count' => $counts[$key] ?? array_sum($counts),
            ];
        }
        $collection = [
            'key' => 'employee-access-holders',
            'heading' => $showRevoked ? 'Revoked access grants' : 'Employee access grants',
            'meta' => RecordQuery::countLabel(count($rows), $total, 'grant', 'grants'),
            'nameColumn' => 'Employee',
            'columns' => ['Account email', 'Role', 'Grant scope', ...($showRevoked ? ['Revoked on'] : [])],
            'identityView' => 'App\Modules\Employees\Views\access_holder_identity',
            'cardView' => 'App\Modules\Employees\Views\access_holder_card',
            'responsiveRows' => true,
            'forceActionMenu' => ! $showRevoked,
            'rows' => $rows,
            'empty' => $showRevoked && $total === 0 ? 'No revoked employee grants yet.' : 'No employee grants match this view.',
        ];

        return compact('collection', 'scopeLinks', 'scopeOptions', 'roles', 'search', 'branch', 'selectedRole', 'activeFilterCount', 'path',
            'usersUrl', 'editors', 'showRevoked', 'activeUrl', 'revokedUrl', 'resetUrl');
    }

    public static function accessHoldersPath(int $companyId, array $return = []): string
    {
        $path = "organization/$companyId/employees/access-holders";
        $params = ['q' => RecordQuery::search($return['return_q'] ?? null)];
        if (($return['return_view'] ?? null) === 'revoked') {
            $params = ['view' => 'revoked'] + $params;
        }
        foreach (['role', 'branch'] as $filter) {
            $value = $return['return_' . $filter] ?? null;
            if (is_string($value) && preg_match('/^[a-z0-9_]{1,24}$/D', $value)) {
                $params[$filter] = $value;
            }
        }
        $params = array_filter($params, static fn (string $value): bool => $value !== '');
        return $path . ($params === [] ? '' : '?' . http_build_query($params));
    }

    private function listUrl(string $path, array $params): string
    {
        return site_url($path) . ($params === [] ? '' : '?' . http_build_query($params));
    }
}
