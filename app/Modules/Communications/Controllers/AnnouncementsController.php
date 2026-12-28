<?php

namespace App\Modules\Communications\Controllers;

use App\Modules\Access\Services\ModuleActionAccess;
use App\Libraries\RecordQuery;
use App\Modules\Communications\Models\AnnouncementModel;
use App\Modules\Communications\Services\AnnouncementPresenter;
use App\Modules\Communications\Services\Announcements;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use DomainException;

final class AnnouncementsController extends OrganizationRecordController
{
    public function index(int $company)
    {
        try {
            [$org, $scope, $permissions, $allowedBranches] = $this->authorizeAction($company, 'announcements', 'view');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$company/announcements";
        $now = Administration::now();
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $model = new AnnouncementModel();
        $presenter = new AnnouncementPresenter();
        $policyReady = db_connect()->fieldExists('requires_ack', 'hr_announcements');
        $filters = $presenter->filters($this->request->getGet(), $policyReady);
        [$notices, $statusCounts] = $model->register($scope, $filters, $now, $page, $allowedBranches);
        $rows = $presenter->rows($notices, $org['timezone'], $now, false);
        $counts = $model->acknowledgmentCounts($scope, array_column(array_filter($rows, static fn (array $row): bool => $row['policy']), 'id'), $allowedBranches);
        $canArchive = ModuleActionAccess::allows($permissions, 'announcements', 'archive');
        $canPublish = ModuleActionAccess::allows($permissions, 'announcements', 'create');
        $rows = array_map(static fn (array $row): array => array_replace($row, [
            'ackCount' => (int) ($counts[$row['id']] ?? 0), 'action' => $canArchive && $row['action'],
        ]), $rows);
        $orgs = new OrganizationReadModel();
        $allBranches = $orgs->branches($scope, $allowedBranches);
        $canPublishCompanyWide = $allowedBranches === null;
        $departments = $orgs->catalog($scope, 'department');
        $branches = array_filter($allBranches, static fn (array $branch): bool => $branch['archived_at'] === null);
        $directory = $presenter->directory($path, $rows, $filters, $statusCounts, $page, $allBranches, $departments, $policyReady);
        return $this->page($directory + compact('org', 'permissions', 'path', 'branches', 'canPublish', 'canPublishCompanyWide', 'policyReady', 'departments') + [
            'section' => 'announcements', 'pageTitle' => lang('Notifications.announcements'),
            'featureView' => 'App\Modules\Communications\Views\admin_directory',
            'timeZone' => $org['timezone'], 'key' => bin2hex(random_bytes(16)),
            'primaryRecordAction' => $canPublish ? ['label' => 'New announcement', 'href' => '#announcement-new', 'editor' => true, 'icon' => 'plus'] : null,
        ]);
    }

    public function publish(int $company)
    {
        try {
            [$org, $scope, , $allowedBranches] = $this->authorizeAction($company, 'announcements', 'create');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->recordWrite("organization/$company/announcements", function () use ($org, $scope, $allowedBranches): void {
            (new Announcements(db_connect()))->publish($scope, $org['timezone'], (int) auth()->id(), $this->request->getPost(), $allowedBranches);
        }, 'Announcement saved.');
    }

    public function archive(int $company, int $id)
    {
        try {
            [, $scope, , $allowedBranches] = $this->authorizeAction($company, 'announcements', 'archive');
        } catch (DomainException) {
            return $this->denied();
        }
        $suffix = AnnouncementPresenter::query($this->registerContext(false));
        return $this->recordWrite("organization/$company/announcements" . $suffix, function () use ($scope, $id, $allowedBranches): void {
            (new Announcements(db_connect()))->archive($scope, (int) auth()->id(), $id, $this->request->getPost('reason'), $allowedBranches);
        }, 'Announcement archived.');
    }

    public function receipts(int $company, int $id)
    {
        try {
            [$org, $scope, $permissions, $allowedBranches] = $this->authorizeAction($company, 'announcements', 'view');
        } catch (DomainException) {
            return $this->denied();
        }
        $model = new AnnouncementModel();
        $policy = $model->published($scope, $allowedBranches)->where('hr_announcements.id', $id)->get()->getRowArray();
        if (empty($policy['requires_ack'])) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'private, no-store');
        }
        $path = "organization/$company/announcements";
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $search = RecordQuery::search($this->request->getGet('q'));
        $receipts = $model->acknowledgments($scope, $id, $page, $search, $allowedBranches);
        $total = $model->acknowledgmentTotal($scope, $id, '', $allowedBranches);
        $matched = $search === '' ? $total : $model->acknowledgmentTotal($scope, $id, $search, $allowedBranches);
        $register = $this->registerContext(true);
        $context = [];
        foreach ($register as $key => $value) {
            $context['from_' . $key] = $value;
        }
        $presenter = new AnnouncementPresenter();
        $data = $presenter->acknowledgments("$path/$id/acknowledgments", $policy, $receipts, $org['timezone'], Administration::now(),
            $total, $matched, $page, $search, $context);
        return $this->page($data + compact('org', 'permissions') + [
            'section' => 'announcements', 'pageTitle' => 'Policy acknowledgments', 'pageDescription' => $policy['title'],
            'featureView' => 'App\Modules\Communications\Views\acknowledgments',
            'primaryRecordAction' => ['label' => 'Back to announcements', 'href' => site_url($path) . AnnouncementPresenter::query($register),
                'icon' => 'list', 'quiet' => true],
        ]);
    }

    private function registerContext(bool $fromReceipt): array
    {
        $query = $this->request->getGet();
        if ($fromReceipt) {
            $register = [];
            foreach (['q', 'status', 'branch', 'department', 'type', 'page'] as $key) {
                $register[$key] = $query['from_' . $key] ?? null;
            }
            $query = $register;
        }
        $policyReady = db_connect()->fieldExists('requires_ack', 'hr_announcements');
        $filters = (new AnnouncementPresenter())->filters($query, $policyReady);
        $context = array_filter($filters, static fn (string $value): bool => $value !== '');
        $page = min(100000, RecordQuery::positiveId($query['page'] ?? null) ?? 1);
        return $context + ($page > 1 ? ['page' => $page] : []);
    }
}
