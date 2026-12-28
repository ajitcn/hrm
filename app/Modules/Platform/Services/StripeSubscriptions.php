<?php

namespace App\Modules\Platform\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Platform\Models\StripeSubscriptionModel;
use App\Modules\Platform\Models\TenantDeliveryModel;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class StripeSubscriptions
{
    private const EVENTS = ['created', 'updated', 'deleted', 'paused', 'resumed'];
    private const STATUSES = [
        'incomplete', 'incomplete_expired', 'trialing', 'active', 'past_due', 'canceled', 'unpaid', 'paused',
    ];

    public function __construct(private BaseConnection $db)
    {
    }

    public static function live(): bool
    {
        return env('billing.stripeMode', 'test') === 'live';
    }

    public static function webhookSecret(): ?string
    {
        $mode = env('billing.stripeMode', 'test');
        $secret = (string) env('billing.stripeWebhookSecret', '');
        if (env('billing.stripeEnabled', false) !== true || ! in_array($mode, ['test', 'live'], true)
            || preg_match('/\Awhsec_[A-Za-z0-9_]+\z/', $secret) !== 1) {
            return null;
        }
        return $secret;
    }

    public static function checkoutLink(int $tenant, bool $live): ?string
    {
        $links = json_decode((string) env('billing.stripeCheckoutLinks', '{}'), true);
        $link = $links[$tenant] ?? null;
        $pattern = $live ? '~\Ahttps://buy\.stripe\.com/[A-Za-z0-9]+\z~' : '~\Ahttps://buy\.stripe\.com/test_[A-Za-z0-9]+\z~';
        return is_string($link) && preg_match($pattern, $link) === 1 ? $link : null;
    }

    public function link(int $tenant, array $form, bool $live): void
    {
        $user = auth()->user();
        if (! AdminAccess::platform($user)) {
            throw new DomainException('Platform access required.');
        }
        $id = WorkInput::text($form['subscription_id'] ?? null, 5, 100, 'Enter the Stripe subscription ID.');
        $reason = WorkInput::text($form['reason'] ?? null, 3, 160, 'Enter a reason of 3 to 160 characters.');
        if (! $this->validId($id, 'sub')) {
            throw new DomainException('Enter a Stripe subscription ID beginning with sub_.');
        }
        $admin = new Administration($this->db);
        $model = new StripeSubscriptionModel($this->db);
        $admin->write(function () use ($tenant, $id, $reason, $live, $user, $admin, $model): void {
            (new TenantDeliveryModel($this->db))->lockTenant($tenant);
            $binding = $model->current($tenant, $live);
            if (($binding['subscription_id'] ?? null) === $id) {
                return;
            }
            if ($binding !== null || $model->byProvider($id, $live) !== null) {
                throw new DomainException('A subscription is already linked. Reconcile the existing link with the billing owner.');
            }
            $now = Administration::now();
            $model->link([
                'tenant_id' => $tenant, 'live_mode' => (int) $live, 'subscription_id' => $id,
                'status' => 'awaiting_event', 'linked_at' => $now, 'updated_at' => $now,
            ]);
            $admin->record((int) $user->id, 'platform.stripe_linked', $tenant, ['tenant_id' => $tenant], null, [
                'live_mode' => $live, 'subscription_fingerprint' => hash('sha256', $id), 'reason' => $reason,
            ]);
        });
    }

    public function receive(string $body, string $header, string $secret, bool $live, int $now): void
    {
        $this->verify($body, $header, $secret, $now);
        $event = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        $types = array_map(static fn (string $type): string => 'customer.subscription.' . $type, self::EVENTS);
        if (! is_array($event) || ! in_array($event['type'] ?? null, $types, true)) {
            return;
        }
        // This endpoint is configured for the platform's own Stripe account.
        if (isset($event['account']) || isset($event['context'])) {
            return;
        }

        $object = $event['data']['object'] ?? [];
        $id = $event['id'] ?? null;
        $subscription = $object['id'] ?? null;
        $created = $event['created'] ?? null;
        $status = $object['status'] ?? null;
        if (($event['livemode'] ?? null) !== $live || ! $this->validId($id, 'evt') || ! $this->validId($subscription, 'sub')
            || ($object['object'] ?? null) !== 'subscription' || ! in_array($status, self::STATUSES, true)
            || ! is_int($created) || $created <= 0 || $created > $now + 300) {
            throw new DomainException('Invalid subscription event.');
        }

        $model = new StripeSubscriptionModel($this->db);
        $binding = $model->byProvider($subscription, $live);
        // MySQL's collation may match IDs that differ in case. The provider ID must match byte for byte.
        if ($binding === null || $binding['subscription_id'] !== $subscription) {
            return;
        }
        $tenant = (int) $binding['tenant_id'];
        (new Administration($this->db))->write(function () use ($model, $tenant, $id, $live, $created, $status): void {
            (new TenantDeliveryModel($this->db))->lockTenant($tenant);
            if ($model->hasEvent($tenant, $live, $id)) {
                return;
            }
            $current = $model->current($tenant, $live);
            $time = Administration::now();
            $model->appendEvent([
                'event_id' => $id, 'tenant_id' => $tenant, 'live_mode' => (int) $live,
                'provider_created' => $created, 'status' => $status, 'received_at' => $time,
            ]);
            $latest = (int) $current['provider_created'];
            if ($created >= $latest) {
                // Stripe reports timestamps in seconds. Conflicting events within one second cannot be safely ordered.
                $model->updateStatus($tenant, $live, [
                    'status' => $created === $latest && $current['status'] !== $status ? 'review_required' : $status,
                    'provider_created' => $created, 'updated_at' => $time,
                ]);
            }
        });
    }

    private function validId(mixed $id, string $prefix): bool
    {
        return is_string($id) && preg_match('/\A' . $prefix . '_[a-zA-Z0-9]{1,96}\z/', $id) === 1;
    }

    private function verify(string $body, string $header, string $secret, int $now): void
    {
        if (strlen($header) > 4096 || strlen($body) > 1048576 || ! str_starts_with($secret, 'whsec_')) {
            throw new DomainException('Invalid webhook signature.');
        }
        $timestamps = [];
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't' && preg_match('/\A[0-9]{1,12}\z/', $value) === 1) {
                $timestamps[] = $value;
            } elseif ($key === 'v1' && preg_match('/\A[a-f0-9]{64}\z/', $value) === 1) {
                $signatures[] = $value;
            }
        }
        if (count($timestamps) === 1 && abs($now - (int) $timestamps[0]) <= 300) {
            $expected = hash_hmac('sha256', $timestamps[0] . '.' . $body, $secret);
            foreach ($signatures as $value) {
                if (hash_equals($expected, $value)) {
                    return;
                }
            }
        }
        throw new DomainException('Invalid webhook signature.');
    }
}
