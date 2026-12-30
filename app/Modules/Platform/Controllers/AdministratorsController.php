<?php

namespace App\Modules\Platform\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Platform\Models\PlatformReadModel;
use App\Modules\Platform\Services\AdministratorAccessPresenter;
use App\Modules\Organizations\Services\Administration;
use DomainException;

final class AdministratorsController extends PlatformController
{
    private const PAGE_SIZE = 25;

    public function access()
    {
        $path = 'admin/access';
        $view = $this->request->getGet('view') === 'grants' ? 'grants' : 'invitations';
        $statuses = AdministratorAccessPresenter::STATUSES[$view];
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), $statuses);
        $active = array_filter($filters, static fn (string $value): bool => $value !== '');
        $query = ($view === 'grants' ? ['view' => $view] : []) + $active;
        $page = $this->pageNumber();
        $model = new PlatformReadModel(db_connect());
        $records = $model->access($view, $filters, $page, self::PAGE_SIZE);
        $data = (new AdministratorAccessPresenter())->prepare(array_slice($records, 0, self::PAGE_SIZE), $view);
        return $this->page('access', $data + [
            'companies' => $model->activeCompanies(), 'invitationCode' => session()->getFlashdata('invite_code'),
            'recordView' => $view, 'path' => $path,
            'pager' => ['page' => $page, 'more' => count($records) > self::PAGE_SIZE, 'filters' => $query],
            'searchForm' => $filters + [
                'path' => $path, 'hidden' => $view === 'grants' ? ['view' => $view] : [],
                'label' => 'Search by email, organization or branch', 'statuses' => $statuses, 'activeCount' => count($active),
                'resetUrl' => site_url($path) . ($view === 'grants' ? '?view=grants' : ''),
            ],
            'returnFields' => ['return_view' => $view, 'return_q' => $filters['q'], 'return_status' => $filters['status'], 'return_page' => (string) $page],
        ]);
    }

    public function invite()
    {
        return $this->change('admin/access', function (Administration $admin): string {
            $email = strtolower(trim($this->input('email')));
            $company = $this->positive($this->request->getPost('company_id'));
            if ($company === null || strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new DomainException('Enter a valid email and select an organization.');
            }
            $result = $admin->inviteWithDelivery((int) auth()->id(), $company, null, 'org_admin', $email);
            session()->remove('invite_code');
            if (isset($result['invite_code'])) {
                session()->setFlashdata('invite_code', $result['invite_code']);
            }
            return $result['message'];
        });
    }

    public function revoke(string $kind, int $id)
    {
        $view = $kind === 'grant' ? 'grants' : 'invitations';
        $query = $view === 'grants' ? ['view' => $view] : [];
        if ($this->input('return_view') === $view) {
            $filters = RecordQuery::filters($this->request->getPost('return_q'), $this->request->getPost('return_status'), AdministratorAccessPresenter::STATUSES[$view]);
            $query += array_filter($filters, static fn (string $value): bool => $value !== '');
            $page = $this->positive($this->request->getPost('return_page')) ?? 1;
            if ($page > 1) {
                $query['page'] = min(100000, $page);
            }
        }
        $path = 'admin/access' . ($query === [] ? '' : '?' . http_build_query($query));
        return $this->change($path, function (Administration $admin) use ($kind, $id): string {
            $table = $kind === 'invite' ? 'hr_invites' : 'hr_access_grants';
            if ($admin->row($table, $id)['role'] !== 'org_admin') {
                throw new DomainException('Select an Organization Admin record.');
            }
            $admin->revoke((int) auth()->id(), $table, $id);
            return 'Access record updated.';
        });
    }

}
