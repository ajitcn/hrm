<?php

namespace App\Modules\Platform\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Platform\Models\TenantDeliveryModel;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class TenantDelivery
{
    public const CHANNELS = ['email' => 'Email', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'];
    public const CYCLES = ['none' => 'No billing cycle', 'monthly' => 'Monthly', 'annual' => 'Annual'];

    public function __construct(private BaseConnection $db)
    {
    }

    public function save(int $tenant, array $form): void
    {
        $user = auth()->user();
        if (! AdminAccess::platform($user)) {
            throw new DomainException('Platform access required.');
        }
        $actor = (int) $user->id;
        $plan = strtoupper(WorkInput::text($form['plan_code'] ?? '', 0, 40, 'Enter a plan code of up to 40 characters.'));
        $cycle = $form['billing_cycle'] ?? '';
        $reason = WorkInput::text($form['reason'] ?? null, 3, 160, 'Enter a reason of 3 to 160 characters.');
        $limit = filter_var($form['seat_limit'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
        $revision = filter_var($form['revision'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $channels = $form['channels'] ?? [];
        if (($plan !== '' && preg_match('/\A[A-Z0-9][A-Z0-9._-]*\z/', $plan) !== 1) || ! is_string($cycle) || ! isset(self::CYCLES[$cycle])
            || $limit === false || $revision === false || ! is_array($channels) || count($channels) > count(self::CHANNELS)) {
            throw new DomainException('Enter a valid plan code, billing cycle, seat target and requested channels.');
        }
        foreach ($channels as $channel) {
            if (! is_string($channel) || ! isset(self::CHANNELS[$channel])) {
                throw new DomainException('Choose an available notification channel.');
            }
        }
        $channels = array_values(array_intersect(array_keys(self::CHANNELS), $channels));
        $planSettings = ($form['plan_controls'] ?? null) === '1';
        $enforce = ($form['enforce_plan'] ?? null) === '1';
        $modules = $form['plan_modules'] ?? [];
        if ($planSettings && (! is_array($modules) || count($modules) > count(TenantEntitlements::MODULES)
            || array_filter($modules, static fn ($module): bool => ! is_string($module) || ! isset(TenantEntitlements::MODULES[$module])) !== [])) {
            throw new DomainException('Choose the available modules from the tenant plan form.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($tenant, $actor, $plan, $cycle, $limit, $revision, $channels, $reason, $planSettings, $enforce, $modules, $admin): void {
            $model = new TenantDeliveryModel($this->db);
            $model->lockTenant($tenant);
            $before = $model->current($tenant, true);
            if ((int) ($before['revision'] ?? 0) !== $revision) {
                throw new DomainException('The delivery profile changed. Reload it before saving.');
            }
            $data = [
                'plan_code' => $plan, 'billing_cycle' => $cycle, 'seat_limit' => $limit,
                'channels' => json_encode($channels, JSON_THROW_ON_ERROR),
            ];
            if ((new TenantEntitlements($this->db))->ready()) {
                $data['enforce_plan'] = $planSettings ? (int) $enforce : (int) ($before['enforce_plan'] ?? 0);
                $data['plan_modules'] = $planSettings ? json_encode(array_values(array_unique($modules)), JSON_THROW_ON_ERROR) : ($before['plan_modules'] ?? null);
                if ($data['enforce_plan'] && ($plan === '' || ($limit > 0 && $limit < $model->activeSeats($tenant, true)))) {
                    throw new DomainException('Enter a plan code and a limit that accommodates the current active employees. Zero allows unlimited seats.');
                }
            } elseif ($planSettings) {
                throw new DomainException('Apply the workspace migration before enforcing a tenant plan.');
            }
            $model->append($data + [
                'tenant_id' => $tenant, 'revision' => $revision + 1, 'actor_id' => $actor,
                'reason' => $reason, 'recorded_at' => Administration::now(),
            ]);
            $admin->record($actor, 'platform.delivery_profile', $tenant, ['tenant_id' => $tenant], $before === null ? null : array_intersect_key($before, $data),
                $data + ['reason' => $reason]);
        });
    }
}
