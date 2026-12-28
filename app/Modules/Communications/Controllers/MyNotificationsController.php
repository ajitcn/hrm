<?php

namespace App\Modules\Communications\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Communications\Models\AnnouncementDeliveryModel;
use App\Modules\Communications\Models\AnnouncementModel;
use App\Modules\Communications\Services\AnnouncementPresenter;
use App\Modules\Communications\Services\AnnouncementDelivery;
use App\Modules\Communications\Services\Announcements;
use App\Modules\Communications\Services\EmployeeReminders;
use App\Modules\Communications\Services\WorkflowReminders;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use App\Modules\Organizations\Services\Administration;
use DateTimeImmutable;

final class MyNotificationsController extends OrganizationRecordController
{
    public function index()
    {
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id());
        if ($employee === null) {
            return $this->denied();
        }
        $path = 'my-notifications';
        $now = Administration::now();
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), AnnouncementPresenter::STAFF_STATES);
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $model = new AnnouncementModel();
        $unread = $model->inbox($employee, $now)->where('r.read_at', null)->countAllResults();
        $inbox = $model->inbox($employee, $now);
        if ($filters['q'] !== '') {
            $inbox->like('hr_announcements.title', $filters['q']);
        }
        if ($filters['status'] !== '') {
            $inbox->where($filters['status'] === 'Unread' ? 'r.read_at' : 'r.read_at !=', null);
        }
        $notices = $inbox->orderBy('hr_announcements.publish_at', 'DESC')->orderBy('hr_announcements.id', 'DESC')
            ->get(26, ($page - 1) * 25)->getResultArray();
        $rows = (new AnnouncementPresenter())->rows(array_slice($notices, 0, 25), $employee['timezone'], $now, true);
        $deliveryReady = db_connect()->tableExists('hr_announcement_delivery_preferences');
        $delivery = $deliveryReady ? (new AnnouncementDeliveryModel())->current($employee, (int) $employee['id']) : null;
        $actor = (int) auth()->id();
        $delivery = (int) ($delivery['user_id'] ?? 0) === $actor ? $delivery : null;
        $action = $deliveryReady ? [
            'label' => lang('Workspace.deliveryPreferences'), 'href' => '#notification-delivery', 'editor' => true, 'icon' => 'edit',
        ] : null;
        $data = compact('path', 'rows') + [
            'heading' => lang('Notifications.announcements'), 'meta' => lang('Notifications.unreadCount', [$unread]),
            'tabs' => RecordQuery::statusTabs($path, ['' => 'All announcements', 'Unread' => 'Unread', 'Read' => 'Read'], $filters['status'], $filters['q']),
            'deliveryReady' => $deliveryReady, 'delivery' => [
                'email' => ($delivery['email_digest'] ?? null) === hash('sha256', (string) auth()->user()->email), 'sms' => ! empty($delivery['sms']),
                'whatsapp' => ! empty($delivery['whatsapp']), 'phoneOnFile' => ! empty($delivery['phone_ciphertext']),
            ],
            'reminders' => [
                ...(new WorkflowReminders(db_connect()))->forEmployee($employee, new DateTimeImmutable()),
                ...(new EmployeeReminders(db_connect()))->forEmployee($employee, new DateTimeImmutable()),
            ],
            'pager' => ['page' => $page, 'more' => count($notices) > 25, 'filters' => array_filter($filters)],
            'search' => $filters + ['path' => $path, 'label' => lang('Notifications.searchTitle'), 'statuses' => AnnouncementPresenter::STAFF_STATES,
                'statusLabels' => lang('Notifications.states'), 'resetUrl' => site_url($path), 'activeCount' => count(array_filter($filters))],
        ];
        return $this->selfRecordPage('components/self_record_page', [
            'feature' => 'App\Modules\Communications\Views\directory', 'title' => lang('Workspace.notifications'),
            'featureData' => $data, 'primaryRecordAction' => $action,
        ]);
    }

    public function delivery()
    {
        $actor = (int) auth()->id();
        if (! db_connect()->tableExists('hr_announcement_delivery_preferences')) {
            return $this->denied();
        }
        return $this->recordWrite('my-notifications', function () use ($actor): void {
            (new AnnouncementDelivery(db_connect()))->preferences($actor, $this->request->getPost());
        }, lang('Workspace.deliverySaved'));
    }

    public function read(int $id)
    {
        $actor = (int) auth()->id();
        $employee = (new EmployeeModel())->activeForAccount($actor);
        if ($employee === null) {
            return $this->denied();
        }
        return $this->recordWrite('my-notifications', function () use ($employee, $actor, $id): void {
            (new Announcements(db_connect()))->markRead($employee, $actor, $id, $this->input('policy_ack') === '1');
        }, lang('Notifications.readSaved'));
    }
}
