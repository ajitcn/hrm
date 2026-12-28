<?php

namespace App\Modules\Attendance\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use App\Modules\Attendance\Services\Attendance;
use App\Modules\Attendance\Services\AttendanceCorrectionPresenter;
use App\Modules\Attendance\Services\AttendanceCorrectionType;
use App\Modules\Attendance\Services\AttendanceCorrections;
use App\Modules\Attendance\Services\MissedCheckout;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DomainException;

final class EmployeeCorrectionsController extends BaseController
{
    public function index()
    {
        $db = db_connect();
        $attendance = new Attendance($db);
        $employee = $attendance->employee((int) auth()->id());
        if ($employee === null) {
            return $this->response->setStatusCode(403)->setBody('Attendance access is unavailable.');
        }
        helper('form');
        $presenter = new AttendanceCorrectionPresenter();
        $requestId = RecordQuery::positiveId($this->request->getGet('request'));
        $corrections = new AttendanceCorrectionModel($db);
        $missedCheckout = null;
        $open = $attendance->open($employee);
        $openCheckout = $open === null ? null : $presenter->missedCheckoutForm($open);
        $expired = $open !== null && MissedCheckout::expired($open, new DateTimeImmutable());
        $requestedSession = RecordQuery::positiveId($this->request->getGet('session'));
        if ($requestId === null && $requestedSession !== null) {
            if (! $expired || (int) $open['id'] !== $requestedSession) {
                return redirect()->to(site_url('my-attendance/corrections'));
            }
            $pending = $corrections->pendingForSession($employee, $requestedSession);
            if ($pending !== null) {
                return redirect()->to(MissedCheckout::reviewUrl((int) $pending['id']));
            }
            $missedCheckout = $openCheckout;
        }
        $checkoutReminder = null;
        if ($expired && $requestId === null && $missedCheckout === null) {
            $sessionId = (int) $open['id'];
            $pending = $corrections->pendingForSession($employee, $sessionId);
            $checkoutReminder = [
                'date' => $openCheckout['dateLabel'],
                'time' => $openCheckout['timeLabel'],
                'label' => $pending === null ? 'Tap Out' : 'View pending request',
                'heading' => $pending === null ? 'Tap Out missing' : 'Tap Out awaiting review',
                'href' => $pending === null ? MissedCheckout::requestUrl($sessionId) : MissedCheckout::reviewUrl((int) $pending['id']),
            ];
        }
        $statuses = AttendanceCorrectionPresenter::STATUS_LABELS;
        $selection = $this->request->getGet('status');
        $status = $requestId === null && is_string($selection) && isset($statuses[$selection]) ? $selection : '';
        $recent = $corrections->own($employee, $requestId);
        $type = $this->request->getGet('type');
        $type = $requestId === null && is_string($type) && isset(AttendanceCorrectionType::LABELS[$type]) ? $type : '';
        $matching = $type === '' ? $recent : array_filter($recent, static fn (array $row): bool =>
            ($row['request_type'] ?? null) === $type);
        $list = $presenter->personalList($matching, $status);
        $statusLinks = [];
        if ($requestId === null && $recent !== []) {
            $url = site_url('my-attendance/corrections');
            foreach (['' => 'All recent requests'] + $statuses as $state => $label) {
                $query = http_build_query(array_filter(['type' => $type, 'status' => $state]));
                $statusLinks[] = [
                    'label' => $label, 'active' => $status === $state,
                    'count' => $state === '' ? $list['recentCount'] : ($list['counts'][$state] ?? 0),
                    'tone' => match ($state) { 'pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', default => 'neutral' },
                    'url' => $query === '' ? $url : $url . '?' . $query,
                ];
            }
        }
        return $this->response->setHeader('Cache-Control', 'private, no-store')->setBody(view('App\Modules\Attendance\Views\my_corrections', $list + [
            'focused' => $requestId !== null,
            'hasRecent' => $recent !== [],
            'selectedType' => $type,
            'filterCount' => (int) ($type !== '') + (int) ($status !== ''),
            'resultLabel' => count($list['requests']) . ' of ' . count($recent) . ' recent requests',
            'status' => $status,
            'statuses' => $statuses,
            'statusLinks' => $statusLinks,
            'requestTypes' => AttendanceCorrectionType::LABELS,
            'openCheckout' => $openCheckout,
            'missedCheckout' => $missedCheckout,
            'checkoutReminder' => $checkoutReminder,
            'key' => bin2hex(random_bytes(16)),
        ]));
    }

    public function submit()
    {
        $db = db_connect();
        $employee = (new Attendance($db))->employee((int) auth()->id());
        if ($employee === null) {
            return $this->response->setStatusCode(403)->setBody('Attendance access is unavailable.');
        }
        $redirect = redirect()->to(site_url('my-attendance/corrections'));
        $value = $this->request->getPost('session_id');
        $sessionId = $value === '' || $value === null ? null : filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        try {
            if ($sessionId === false) {
                throw new DomainException('Select a valid recorded session.');
            }
            (new AttendanceCorrections($db))->request(
                $employee, $sessionId, $this->value('work_date'), $this->value('in_local'), $this->value('out_local'),
                $this->value('reason'), $this->value('request_key'), new DateTimeImmutable(),
                $this->request->getPost('request_type') === null ? null : $this->value('request_type'),
                matchSubmittedTimes: $value === null,
            );
            return $redirect->with('admin_notice', 'Attendance correction sent for review.');
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            if ((int) $error->getCode() === 1054 && str_contains($error->getMessage(), 'request_type')) {
                log_message('error', 'Attendance corrections require migration AddAttendanceCorrectionRequestType. Run php spark migrate -n App.');
                return $redirect->with('admin_error', 'Your correction was not saved. Ask your administrator to apply the attendance corrections database update before retrying.');
            }
            log_message('error', 'Attendance correction save failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to save the correction. Check your requests before retrying.');
        }
    }

    private function value(string $key): string
    {
        $value = $this->request->getPost($key);
        return is_string($value) ? trim($value) : '';
    }
}
