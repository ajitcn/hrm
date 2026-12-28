<?php

namespace App\Modules\Organizations\Services;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;

final class AccessDirectoryPresenter
{
    public const STATUSES = ['invitations' => ['Pending', 'Accepted', 'Expired', 'Revoked'], 'grants' => ['Active', 'Revoked']];

    public function prepare(array $records, array $branches, array $roles, string $view, array $filters): array
    {
        $invitations = $view === 'invitations';
        $now = Administration::now();
        $roleLabels = AdminAccess::ROLES;
        $customRoles = [];
        foreach ($roles as $role) {
            $key = 'custom_' . $role['id'];
            $roleLabels[$key] = $role['name'];
            $customRoles[$key] = ['name' => $role['name'], 'scope' => 'organization'];
        }
        $branchNames = array_column($branches, 'name', 'id');
        $activeBranches = array_column(array_filter($branches, static fn ($branch) => $branch['archived_at'] === null), 'name', 'id');
        $inviteRoleGroups = [
            'Built-in roles' => [
                'hr' => ['name' => $roleLabels['hr'], 'scope' => 'optional'],
                'branch_manager' => ['name' => $roleLabels['branch_manager'], 'scope' => 'required', 'disabled' => $activeBranches === []],
            ],
            'Custom roles' => $customRoles,
        ];
        $activeHrGrants = [];
        if (! $invitations) {
            foreach ($records as $record) {
                if ($record['role'] === 'hr' && $record['revoked_at'] === null
                    && ($record['branch_id'] === null || isset($activeBranches[$record['branch_id']]))) {
                    $activeHrGrants[$record['user_id']] = ($activeHrGrants[$record['user_id']] ?? 0) + 1;
                }
            }
        }
        $rows = $editors = [];
        foreach ($records as $record) {
            $status = match (true) {
                $record['revoked_at'] !== null => 'Revoked',
                ! $invitations => 'Active',
                $record['accepted_at'] !== null => 'Accepted',
                $record['expires_at'] > $now => 'Pending',
                default => 'Expired',
            };
            $name = $record['email'] ?? ('User #' . $record['user_id']);
            $role = $roleLabels[$record['role']] ?? $record['role'];
            $branch = $record['branch_id'] === null ? 'Entire organization' : ($branchNames[$record['branch_id']] ?? 'Unavailable branch');
            $caseReview = [];
            if (! $invitations && $status === 'Active' && $record['role'] === 'hr'
                && ($record['branch_id'] === null || isset($activeBranches[$record['branch_id']]))) {
                $caseReview = ['badge' => 'Included with HR', 'tone' => 'success'];
            }
            $reviewSearch = $caseReview === [] ? '' : ' Confidential case review ' . $caseReview['badge'];
            if (! RecordQuery::applies($filters, "$name $role $branch$reviewSearch", $status)) {
                continue;
            }
            [$operation, $label, $hint] = match (true) {
                $status === 'Pending' => ['cancel', 'Cancel invitation', 'The invitation code will stop working.'],
                $status === 'Active' => ['revoke', 'Revoke access', 'This user will lose this grant immediately.'],
                ! $invitations => ['restore', 'Restore access', 'This will restore the grant for its recorded scope.'],
                default => [null, '', ''],
            };
            $editorId = 'access-' . $view . '-' . $record['id'];
            $actions = [];
            if ($operation !== null) {
                $tone = $operation === 'restore' ? 'success' : 'danger';
                $actions[] = [
                    'label' => $label, 'ariaLabel' => "$label for $name", 'href' => '#' . $editorId,
                    'editor' => true, 'quiet' => true, 'compact' => true, 'tone' => $tone,
                    'icon' => $operation === 'restore' ? 'restore' : 'exit',
                ];
                $editor = compact('editorId', 'name', 'operation', 'label', 'hint', 'tone', 'role', 'branch') + ['id' => (int) $record['id']];
                if ($operation === 'revoke' && $record['role'] === 'hr') {
                    $includesGrant = $record['branch_id'] === null || isset($activeBranches[$record['branch_id']]);
                    $editor['otherHrGrants'] = ($activeHrGrants[$record['user_id']] ?? 0) - (int) $includesGrant;
                }
                $editors[] = $editor;
            }
            $statusCell = ['badge' => $status, 'tone' => match ($status) {
                'Accepted', 'Active' => 'success',
                'Pending' => 'warning',
                'Expired' => 'neutral',
                'Revoked' => 'danger',
            }];
            $rows[] = [
                'name' => $name,
                'cells' => [
                    ['badge' => $role, 'tone' => 'info'],
                    $record['branch_id'] === null ? ['badge' => $branch, 'tone' => 'neutral'] : $branch,
                    $statusCell,
                    ...($invitations ? [] : [$caseReview]),
                ],
                'card' => ['icon' => $invitations ? 'mail' : 'key', 'role' => $role, 'scope' => $branch, 'status' => $statusCell, 'caseReview' => $caseReview],
                'actions' => $actions,
            ];
        }
        $noun = $invitations ? 'invitation' : 'access grant';
        return compact('editors', 'inviteRoleGroups', 'activeBranches') + [
            'collection' => [
                'key' => $view, 'heading' => $invitations ? 'Invitations' : 'Access grants', 'nameColumn' => 'Account',
                'columns' => ['Role', 'Scope', 'Status', ...($invitations ? [] : ['Confidential case review'])], 'rows' => $rows,
                'responsiveRows' => true, 'identityIcon' => $invitations ? 'mail' : 'key',
                'cardView' => 'components/access_record_card',
                'meta' => RecordQuery::countLabel(count($rows), count($records), $noun, $noun . 's'),
                'empty' => $records === [] ? "No {$noun}s yet." : 'No records match these filters.',
            ],
        ];
    }
}
