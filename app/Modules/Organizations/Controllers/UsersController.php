<?php

namespace App\Modules\Organizations\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\AccessDirectoryPresenter;
use App\Modules\Organizations\Services\Administration;
use DomainException;

final class UsersController extends OrganizationController
{
    public function index(int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->authorize($id, 'users');
        } catch (DomainException) {
            return $this->denied();
        }

        $section = 'users';
        $path = "organization/$id/users";
        $recordView = $this->request->getGet('view') === 'grants' ? 'grants' : 'invitations';
        $statuses = AccessDirectoryPresenter::STATUSES[$recordView];
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), $statuses);
        $records = new OrganizationReadModel(db_connect());
        $rows = $recordView === 'invitations'
            ? $records->invitations($scope)
            : $records->grants($scope)->where('g.role !=', 'org_admin')->get()->getResultArray();
        $data = compact('org', 'section', 'permissions', 'recordView', 'filters') + [
            'invitationCode' => session()->getFlashdata('invite_code'),
            'searchForm' => $filters + [
                'path' => $path, 'resetUrl' => site_url($path) . '?view=' . $recordView,
                'hidden' => ['view' => $recordView], 'label' => 'Search by email, role or scope',
                'statuses' => $statuses, 'activeCount' => count(array_filter($filters, static fn ($value): bool => $value !== '')),
            ],
        ] + (new AccessDirectoryPresenter())->prepare($rows, $records->branches($scope), $records->catalog($scope, 'role'), $recordView, $filters);
        return $this->page($data);
    }

    protected function sectionLocation(int $id, string $section): string
    {
        $url = parent::sectionLocation($id, $section);
        $view = $this->input('return_view') === 'grants' ? 'grants' : 'invitations';
        $filters = RecordQuery::filters($this->request->getPost('return_q'), $this->request->getPost('return_status'), AccessDirectoryPresenter::STATUSES[$view]);
        if ($view === 'grants' && $this->input('action') === 'revoke' && $filters['status'] === 'Active') {
            $filters['status'] = 'Revoked';
        }
        $query = array_filter($filters, static fn ($value): bool => $value !== '');
        if ($view === 'grants') {
            $query = ['view' => $view] + $query;
        }
        return $query === [] ? $url : $url . '?' . http_build_query($query);
    }

    public function save(int $id)
    {
        return $this->saveSection($id, 'users');
    }

    protected function saveFeature(Administration $admin, int $actor, array $org, array $scope, array $permissions, string $section): string
    {
        return $this->saveUserRecord($admin, $actor, (int) $scope['company_id'], $scope);
    }

    private function saveUserRecord(Administration $admin, int $actor, int $company, array $scope): string
    {
        $action = $this->input('action');
        if (in_array($action, ['enable_case_review', 'disable_case_review'], true)) {
            throw new DomainException('Confidential case review is included in the HR role for its assigned scope.');
        }
        if ($action === 'restore') {
            $grant = $this->scopedRow('hr_access_grants', $scope, $this->number('id'));
            $admin->restoreGrant($actor, $scope, (int) $grant['id']);
            return 'Access restored.';
        }
        if (in_array($action, ['cancel', 'revoke'], true)) {
            $table = $action === 'cancel' ? 'hr_invites' : 'hr_access_grants';
            $row = $this->scopedRow($table, $scope, $this->number('id'));
            if ($row['role'] === 'org_admin') {
                throw new DomainException('Only Platform Super Admins can revoke Organization Admin access.');
            }
            $revoked = $admin->revoke($actor, $table, (int) $row['id'], $scope + ['role' => $row['role']]);
            if ($action === 'cancel') {
                return $revoked ? 'Invitation canceled.' : 'The invitation is already closed.';
            }
            return $revoked ? 'Access grant revoked.' : 'This access grant was already revoked.';
        }

        $role = $this->input('role');
        $email = strtolower($this->input('email'));
        if ($role === 'employee') {
            throw new DomainException('Save the employee details in Employees before creating an invitation.');
        }
        if ($role === 'org_admin' || strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Enter a valid email and organization role.');
        }
        $result = $admin->inviteWithDelivery($actor, $company, $this->number('branch_id'), $role, $email);
        session()->remove('invite_code');
        if (isset($result['invite_code'])) {
            session()->setFlashdata('invite_code', $result['invite_code']);
        }
        return $result['message'];
    }

}
