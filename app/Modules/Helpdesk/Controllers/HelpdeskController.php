<?php

namespace App\Modules\Helpdesk\Controllers;

use App\Modules\Access\Services\ModuleActionAccess;
use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Helpdesk\Models\SupportMessageModel;
use App\Modules\Helpdesk\Models\SupportTicketModel;
use App\Modules\Helpdesk\Services\Helpdesk;
use App\Modules\Helpdesk\Services\SupportPresenter;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DomainException;

final class HelpdeskController extends OrganizationRecordController
{
    public function index(?int $company = null)
    {
        try {
            [$scope, $owner, $org, $permissions, $path, $allowedBranches] = $this->access($company);
            $presenter = new SupportPresenter();
            $filters = $presenter->filters($this->request->getGet(), $owner === null);
            $branches = $owner === null ? (new OrganizationReadModel())->branches($scope, $allowedBranches) : [];
            if ($filters['branch'] !== '' && ! in_array((int) $filters['branch'], array_map('intval', array_column($branches, 'id')), true)) {
                return $this->denied();
            }
            $page = $this->directoryPage();
            [$records, $counts] = (new SupportTicketModel())->directory($scope, $owner, $filters, $page, $allowedBranches);
            $data = $presenter->directory($path, $records, $counts, $filters, $page, $branches, ($org ?? $scope)['timezone']);
        } catch (DomainException) {
            return $this->denied();
        }
        $data += compact('path', 'org', 'permissions') + [
            'categories' => Helpdesk::CATEGORIES, 'key' => bin2hex(random_bytes(16)),
            'primaryRecordAction' => $owner === null ? null : ['label' => 'Ask HR', 'href' => '#support-new', 'editor' => true, 'icon' => 'plus'],
        ];
        return $this->show('directory', $owner === null ? 'HR helpdesk' : 'My HR helpdesk requests', $data);
    }

    public function teamDetail(int $company, int $id)
    {
        return $this->detail($id, $company);
    }

    public function detail(int $id, ?int $company = null)
    {
        try {
            [$scope, $owner, $org, $permissions, $back, $allowedBranches] = $this->access($company);
            $ticket = $this->find($scope, $owner, $id, $allowedBranches);
            $history = (new SupportMessageModel())->history($ticket);
            $data = (new SupportPresenter())->detail($ticket, $history, ($org ?? $scope)['timezone']);
        } catch (DomainException) {
            return $this->denied();
        }
        $actions = $owner !== null || ModuleActionAccess::allows($permissions, 'helpdesk', 'update')
            ? (new Helpdesk(db_connect()))->actions($ticket, (int) auth()->id(), $owner === null) : [];
        $suffix = $this->directoryQuery($owner === null);
        $path = "$back/$id" . $suffix;
        $back = site_url($back) . $suffix;
        $primary = $actions === [] ? null : ['label' => 'Update request', 'href' => '#support-reply', 'editor' => true, 'icon' => 'edit'];
        return $this->show('detail', $data['title'], $data + compact('org', 'permissions', 'actions', 'path', 'back') + [
            'primaryRecordAction' => $primary,
        ]);
    }

    public function open()
    {
        try {
            [$employee] = $this->access(null);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->recordWrite('my-helpdesk', function () use ($employee): string {
            $id = (new Helpdesk(db_connect()))->create($employee, (int) auth()->id(), $this->request->getPost());
            return "my-helpdesk/$id";
        }, 'Helpdesk request opened.');
    }

    public function teamReply(int $company, int $id)
    {
        return $this->reply($id, $company);
    }

    public function reply(int $id, ?int $company = null)
    {
        try {
            [$scope, $owner, , , $path, $allowedBranches] = $this->access($company, 'update');
            $ticket = $this->find($scope, $owner, $id, $allowedBranches);
        } catch (DomainException) {
            return $this->denied();
        }
        $return = "$path/$id" . $this->directoryQuery($owner === null);
        return $this->recordWrite($return, function () use ($ticket, $owner, $allowedBranches): void {
            (new Helpdesk(db_connect()))->respond($ticket, (int) auth()->id(), $owner, $this->request->getPost(), $allowedBranches);
        }, 'Request updated.');
    }

    private function directoryPage(): int
    {
        return min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
    }

    private function directoryQuery(bool $team): string
    {
        $filters = (new SupportPresenter())->filters($this->request->getGet(), $team);
        return SupportPresenter::query($filters, $this->directoryPage());
    }

    private function find(array $scope, ?int $owner, int $id, ?array $branches): array
    {
        return (new SupportTicketModel())->visible($scope, $owner, $branches)->where('hr_support_tickets.id', $id)->get()->getRowArray()
            ?? throw new DomainException('Request access denied.');
    }

    private function access(?int $company, string $action = 'view'): array
    {
        if ($company !== null) {
            [$org, $scope, $permissions, $branches] = $this->authorizeAction($company, 'helpdesk', $action);
            return [$scope, null, $org, $permissions, "organization/$company/helpdesk", $branches];
        }
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id()) ?? throw new DomainException('Employee access denied.');
        return [$employee, (int) $employee['id'], null, [], 'my-helpdesk', null];
    }

    private function show(string $view, string $title, array $data)
    {
        $feature = 'App\Modules\Helpdesk\Views\\' . $view;
        if ($data['org'] === null) {
            return $this->selfRecordPage('components/self_record_page', [
                'feature' => $feature, 'title' => $title, 'featureData' => $data, 'primaryRecordAction' => $data['primaryRecordAction'],
            ]);
        }
        return $this->page($data + ['section' => 'helpdesk', 'pageTitle' => $title, 'featureView' => $feature]);
    }
}
