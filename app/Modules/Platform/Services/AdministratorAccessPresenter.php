<?php

namespace App\Modules\Platform\Services;

use App\Modules\Access\Services\AdminAccess;

final class AdministratorAccessPresenter
{
    public const STATUSES = [
        'invitations' => ['Pending', 'Accepted', 'Expired', 'Revoked', 'Suspended'],
        'grants' => ['Granted', 'Revoked', 'Suspended'],
    ];

    public function prepare(array $records, string $view): array
    {
        $invitations = $view === 'invitations';
        $icon = $invitations ? 'mail' : 'key';
        $heading = $invitations ? 'Invitations' : 'Access grants';
        $role = AdminAccess::ROLES['org_admin'];
        $rows = $editors = [];
        foreach ($records as $record) {
            $name = $record['email'] ?? 'User #' . $record['user_id'];
            $organization = $record['company'];
            $scope = $record['branch'] ?? 'All branches';
            $status = [
                'badge' => $record['status'],
                'tone' => match ($record['status']) {
                    'Accepted', 'Granted' => 'success',
                    'Pending', 'Suspended' => 'warning',
                    'Revoked' => 'danger',
                    default => 'neutral',
                },
            ];
            $actions = [];
            $canRevoke = $invitations
                ? in_array($record['status'], ['Pending', 'Suspended'], true)
                : $record['status'] !== 'Revoked';
            if ($canRevoke) {
                $id = (int) $record['id'];
                $kind = $invitations ? 'invite' : 'grant';
                $label = $invitations ? 'Cancel invitation' : 'Revoke access';
                $hint = $invitations ? 'The invitation code will stop working.' : 'This user will lose this access grant immediately.';
                $editorId = "platform-access-$kind-$id";
                $actions[] = [
                    'label' => $label, 'ariaLabel' => "$label for $name in $organization", 'href' => "#$editorId",
                    'icon' => 'exit', 'tone' => 'danger', 'quiet' => true, 'compact' => true, 'editor' => true,
                ];
                $editors[] = compact('name', 'organization', 'label', 'hint', 'editorId') + ['path' => "admin/access/$kind/$id/revoke"];
            }
            $rows[] = [
                'name' => $name, 'cells' => [$organization, $scope, $status], 'actions' => $actions,
                'card' => compact('icon', 'role', 'organization', 'scope', 'status'),
            ];
        }

        return [
            'editors' => $editors,
            'collection' => [
                'key' => "platform-$view", 'heading' => $heading, 'nameColumn' => 'Account',
                'columns' => ['Organization', 'Scope', 'Status'], 'rows' => $rows, 'responsiveRows' => true,
                'identityIcon' => $icon, 'cardView' => 'components/access_record_card',
                'empty' => $invitations ? 'No invitations found.' : 'No access grants found.',
            ],
        ];
    }
}
