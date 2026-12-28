<?php

namespace App\Modules\Communications\Services;

use App\Modules\Communications\Models\AnnouncementDeliveryModel;
use App\Modules\Communications\Models\AnnouncementModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Platform\Models\TenantDeliveryModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;
use Throwable;

final class AnnouncementDelivery
{
    private AnnouncementDeliveryModel $model;
    private EmployeeModel $employees;
    private Administration $administration;

    public function __construct(private BaseConnection $db)
    {
        $this->model = new AnnouncementDeliveryModel($db);
        $this->employees = new EmployeeModel($db);
        $this->administration = new Administration($db);
    }

    public function preferences(int $actor, array $form): void
    {
        $employee = $this->employees->activeForAccount($actor) ?? throw new DomainException(lang('Notifications.employeeRequired'));
        $scope = ['tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id']];
        $this->administration->write(function () use ($scope, $employee, $actor, $form): void {
            $this->employees->lockForChange($scope, (int) $employee['id']);
            $current = $this->employees->activeForAccount($actor);
            if (($current['id'] ?? null) !== $employee['id']) {
                throw new DomainException(lang('Notifications.accountChanged'));
            }
            $before = $this->model->current($scope, (int) $employee['id']);
            $email = $this->email($actor);
            $sms = ($form['sms'] ?? null) === '1';
            $whatsapp = ($form['whatsapp'] ?? null) === '1';
            $phone = is_string($form['phone'] ?? null) ? trim($form['phone']) : '';
            $encrypted = null;
            if ($sms || $whatsapp) {
                if ($phone !== '' && preg_match('/\A\+[1-9][0-9]{7,14}\z/', $phone) === 1) {
                    $encrypted = (new EmployeeRecordEncryption())->seal($phone);
                } elseif ($phone === '' && (int) ($before['user_id'] ?? 0) === $actor && $before['phone_ciphertext'] !== null) {
                    $encrypted = $before['phone_ciphertext'];
                } else {
                    throw new DomainException(lang('Notifications.phoneRequired'));
                }
            }
            $optedIntoEmail = ($form['email'] ?? null) === '1';
            if ($optedIntoEmail && $email === null) {
                throw new DomainException(lang('Notifications.emailRequired'));
            }
            $preferences = [
                'email_digest' => $optedIntoEmail ? hash('sha256', $email) : null, 'user_id' => $actor,
                'sms' => (int) $sms, 'whatsapp' => (int) $whatsapp,
                'phone_ciphertext' => $encrypted, 'updated_at' => Administration::now(),
            ];
            $this->model->savePreferences($scope, (int) $employee['id'], $preferences);
            $this->administration->record($actor, 'announcement.delivery_preferences', (int) $employee['id'], $scope,
                $before === null ? null : $this->channels($before), $this->channels($preferences));
        });
    }

    public function forAnnouncement(int $company, int $notice, bool $send, AnnouncementTransport $transport): array
    {
        if (! $this->db->tableExists('hr_announcement_delivery_preferences') || ! $this->db->tableExists('hr_announcement_deliveries')) {
            throw new DomainException('Apply the announcement delivery migration before checking recipients.');
        }
        $org = (new OrganizationReadModel($this->db))->activeCompany($company);
        if ($org === null || ($send && env('notifications.outboundEnabled', false) !== true)) {
            throw new DomainException('Choose an active company and enable outbound delivery before sending.');
        }
        $scope = ['tenant_id' => $org['tenant_id'], 'company_id' => $company];
        $announcements = new AnnouncementModel($this->db);
        if ($announcements->published($scope)->where([
            'hr_announcements.id' => $notice, 'hr_announcements.archive_at' => null,
            'hr_announcements.publish_at <=' => Administration::now(),
        ])->countAllResults() !== 1) {
            throw new DomainException('Choose a current published announcement in this organization.');
        }

        $requested = $this->requestedChannels((int) $scope['tenant_id']);
        $available = array_filter(AnnouncementTransport::CHANNELS, $transport->configured(...));
        $totals = ['eligible' => 0, 'accepted' => 0, 'review' => 0];
        $totals['needsSetup'] = array_values(array_diff($requested, $available));
        $after = 0;
        while (($batch = $this->model->batch($scope, $after)) !== []) {
            foreach ($batch as $preference) {
                $after = (int) $preference['employee_id'];
                foreach (array_keys(array_filter($this->channels($preference))) as $channel) {
                    $key = $scope + ['employee_id' => $after, 'announcement_id' => $notice, 'channel' => $channel];
                    if (! in_array($channel, $available, true)) {
                        continue;
                    }
                    if (! $send) {
                        $totals['eligible'] += (int) ($this->destination($scope, $key) !== null);
                        continue;
                    }
                    $destination = $this->administration->write(function () use ($scope, $key): ?string {
                        (new TenantDeliveryModel($this->db))->lockTenant((int) $scope['tenant_id']);
                        (new OrganizationReadModel($this->db))->lock($scope);
                        $this->employees->lockForChange($scope, $key['employee_id']);
                        $destination = $this->destination($scope, $key);
                        if ($destination !== null) {
                            $current = $this->model->current($scope, $key['employee_id']);
                            $this->model->reserve($key, (int) $current['user_id'], Administration::now());
                        }
                        return $destination;
                    });
                    if ($destination === null) {
                        continue;
                    }
                    $totals['eligible']++;
                    try {
                        $accepted = $transport->send($channel, $destination);
                    } catch (Throwable) {
                        // Provider exceptions may include contact details. An ambiguous attempt requires operator review.
                        $accepted = false;
                    }
                    $this->model->finish($key, $accepted, Administration::now());
                    $totals[$accepted ? 'accepted' : 'review']++;
                }
            }
        }
        return $totals + ['attempts' => $this->model->counts($scope, $notice)];
    }

    private function destination(array $scope, array $key): ?string
    {
        $preference = $this->model->current($scope, $key['employee_id']);
        if ($preference === null || $this->model->attempted($key)
            || ! in_array($key['channel'], $this->requestedChannels((int) $scope['tenant_id']), true)) {
            return null;
        }
        $account = (int) $preference['user_id'];
        $employee = $this->employees->activeForAccount($account);
        if ((int) ($employee['id'] ?? 0) !== $key['employee_id'] || (int) $employee['company_id'] !== (int) $scope['company_id']
            || (int) $employee['tenant_id'] !== (int) $scope['tenant_id']
            || (new AnnouncementModel($this->db))->audience($employee, Administration::now())
                ->where('hr_announcements.id', $key['announcement_id'])->countAllResults() !== 1) {
            return null;
        }
        $email = $this->email($account);
        if ($email === null) {
            return null;
        }
        if ($key['channel'] === 'email') {
            return hash_equals($preference['email_digest'] ?? '', hash('sha256', $email)) ? $email : null;
        }
        if (! $preference[$key['channel']] || $preference['phone_ciphertext'] === null) {
            return null;
        }
        $phone = (new EmployeeRecordEncryption())->open($preference['phone_ciphertext']);
        $secret = (string) env('notifications.phoneVerificationKey', '');
        $verified = array_map('trim', explode(',', (string) env('notifications.verifiedPhoneDigests', '')));
        $fingerprint = $scope['tenant_id'] . ':' . $scope['company_id'] . ':' . $key['employee_id'] . ':' . $phone;
        return strlen($secret) >= 32 && in_array(hash_hmac('sha256', $fingerprint, $secret), $verified, true) ? $phone : null;
    }

    private function requestedChannels(int $tenant): array
    {
        $profile = (new TenantDeliveryModel($this->db))->current($tenant);
        return json_decode($profile['channels'] ?? '[]', true, flags: JSON_THROW_ON_ERROR);
    }

    private function channels(array $preference): array
    {
        return ['email' => $preference['email_digest'] !== null, 'sms' => (bool) $preference['sms'], 'whatsapp' => (bool) $preference['whatsapp']];
    }

    private function email(int $account): ?string
    {
        $user = auth()->getProvider()->findById($account);
        $email = $user?->email;
        return $user !== null && $user->isActivated() && ! $user->isBanned() && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
