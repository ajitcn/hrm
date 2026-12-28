<?php

namespace App\Modules\Helpdesk\Services;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Helpdesk\Models\SupportMessageModel;
use App\Modules\Helpdesk\Models\SupportTicketModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class Helpdesk
{
    public const CATEGORIES = ['hr' => 'General HR', 'documents' => 'Documents', 'access' => 'Account access', 'policy' => 'Policy question'];
    public const STATES = ['open' => 'Open', 'waiting' => 'Awaiting employee', 'resolved' => 'Resolved', 'closed' => 'Closed'];

    private Administration $admin;
    private SupportTicketModel $tickets;
    private SupportMessageModel $messages;
    private EmployeeRecordEncryption $encryption;

    public function __construct(private BaseConnection $db)
    {
        $this->admin = new Administration($db);
        $this->tickets = new SupportTicketModel($db);
        $this->messages = new SupportMessageModel($db);
        $this->encryption = new EmployeeRecordEncryption();
    }

    public function create(array $employee, int $actor, array $form): int
    {
        $scope = $this->scope($employee);
        $category = WorkInput::text($form['category'] ?? null, 1, 20, 'Choose a category.');
        $subject = WorkInput::text($form['subject'] ?? null, 3, 120, 'Enter a subject of 3 to 120 characters.');
        $message = WorkInput::text($form['message'] ?? null, 3, 2000, 'Enter a message of 3 to 2,000 characters.');
        $key = $form['request_key'] ?? null;
        if (! isset(self::CATEGORIES[$category]) || ! is_string($key) || preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1) {
            throw new DomainException('Choose an available category and reload the form if needed.');
        }
        return $this->admin->write(function () use ($scope, $employee, $actor, $category, $subject, $message, $key): int {
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, (int) $employee['id']);
            $current = $employees->activeForAccount($actor);
            if ($current === null || (int) $current['id'] !== (int) $employee['id']) {
                throw new DomainException('Employee access denied.');
            }
            $previous = $this->tickets->replay($current, $key);
            if ($previous !== null) {
                $first = $this->messages->firstMessage($previous);
                if ($first !== null && $previous['category'] === $category && $subject === $this->encryption->open($previous['subject'])
                    && $message === $this->encryption->open($first['message'])) {
                    return (int) $previous['id'];
                }
                throw new DomainException('Open a new form to submit a different request.');
            }
            $record = $scope + [
                'employee_id' => $current['id'], 'branch_id' => $current['branch_id'], 'subject' => $this->encryption->seal($subject),
                'category' => $category, 'status' => 'open', 'revision' => 1, 'request_key' => $key, 'updated_at' => Administration::now(),
            ];
            $record['id'] = $this->tickets->add($record);
            $this->append($record, $actor, 'employee', $message, null);
            return $record['id'];
        });
    }

    public function actions(array $ticket, int $actor, bool $staff): array
    {
        $owner = (int) $ticket['employee_user_id'] === $actor;
        if ($ticket['status'] === 'closed' || $staff === $owner) {
            return [];
        }
        if ($owner) {
            return $ticket['status'] === 'resolved' ? ['open' => 'Reopen request', 'closed' => 'Confirm resolution'] : ['open' => 'Reply'];
        }
        return $ticket['status'] === 'resolved' ? ['closed' => 'Close request', 'open' => 'Reopen request'] : [
            'open' => 'Reply', 'waiting' => 'Ask employee for information', 'resolved' => 'Mark resolved',
        ];
    }

    public function respond(array $ticket, int $actor, ?int $owner, array $form, ?array $branches = null): void
    {
        $status = WorkInput::text($form['status'] ?? null, 1, 16, 'Select an available action.');
        $message = WorkInput::text($form['message'] ?? null, 3, 2000, 'Enter a reply of 3 to 2,000 characters.');
        $revision = WorkInput::id($form['revision'] ?? null, 'Reload the request.');
        $this->admin->write(function () use ($ticket, $actor, $owner, $status, $message, $revision, $branches): void {
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($ticket, (int) $ticket['employee_id']);
            $current = $this->tickets->visible($ticket, $owner, $branches)->where('hr_support_tickets.id', $ticket['id'])->get()->getRowArray();
            if ($current === null || (int) $current['revision'] !== $revision || ! isset($this->actions($current, $actor, $owner === null)[$status])) {
                throw new DomainException('This request has changed or the selected action is unavailable.');
            }
            if ($owner !== null && (int) ($employees->activeForAccount($actor)['id'] ?? 0) !== $owner) {
                throw new DomainException('Employee access denied.');
            }
            $changes = ['status' => $status, 'revision' => $revision + 1, 'updated_at' => Administration::now()];
            if (! $this->tickets->revise($current, $changes)) {
                throw new DomainException('This request changed. Reload it before continuing.');
            }
            $this->append($changes + $current, $actor, $owner === null ? 'helpdesk' : 'employee', $message, $current['status']);
        });
    }

    private function append(array $ticket, int $actor, string $sender, string $message, ?string $before): void
    {
        $scope = $this->scope($ticket);
        $this->messages->add($scope + [
            'ticket_id' => $ticket['id'], 'revision' => $ticket['revision'], 'actor_id' => $actor,
            'sender' => $sender, 'status' => $ticket['status'], 'message' => $this->encryption->seal($message), 'recorded_at' => $ticket['updated_at'],
        ]);
        $this->admin->record($actor, 'helpdesk.' . $ticket['status'], (int) $ticket['id'], $scope + ['branch_id' => $ticket['branch_id']],
            $before === null ? null : ['status' => $before], ['status' => $ticket['status'], 'revision' => $ticket['revision']]);
    }

    private function scope(array $employee): array
    {
        return array_intersect_key($employee, array_flip(['tenant_id', 'company_id']));
    }
}
