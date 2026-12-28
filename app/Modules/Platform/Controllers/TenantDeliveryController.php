<?php

namespace App\Modules\Platform\Controllers;

use App\Modules\Communications\Services\AnnouncementTransport;
use App\Modules\Platform\Models\PlatformReadModel;
use App\Modules\Platform\Models\StripeSubscriptionModel;
use App\Modules\Platform\Models\TenantDeliveryModel;
use App\Modules\Platform\Services\TenantDelivery;
use App\Modules\Platform\Services\TenantEntitlements;
use App\Modules\Platform\Services\StripeSubscriptions;
use DomainException;

final class TenantDeliveryController extends PlatformController
{
    public function index()
    {
        $db = db_connect();
        $tenants = array_column((new PlatformReadModel($db))->tenants(), 'name', 'id');
        $requested = $this->positive($this->request->getGet('tenant'));
        $tenant = $requested ?? (int) array_key_first($tenants);
        if ($tenant > 0 && ! isset($tenants[$tenant])) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Tenant unavailable.');
        }
        $model = new TenantDeliveryModel($db);
        $profile = $tenant > 0 ? $model->current($tenant) : null;
        $entitlements = new TenantEntitlements($db);
        $desired = $profile === null ? [] : json_decode($profile['channels'], true, flags: JSON_THROW_ON_ERROR);
        $stripeEnabled = $this->stripeEnabled();
        $stripeLive = StripeSubscriptions::live();
        $subscription = $tenant > 0 && $stripeEnabled ? (new StripeSubscriptionModel())->current($tenant, $stripeLive) : null;
        $transport = new AnnouncementTransport();
        $outbound = env('notifications.outboundEnabled', false) === true && $db->tableExists('hr_announcement_deliveries');
        $deliveryStates = [];
        foreach (TenantDelivery::CHANNELS as $channel => $label) {
            $deliveryStates[$label] = match (true) {
                ! in_array($channel, $desired, true) => ['badge' => 'Disabled', 'tone' => 'neutral'],
                $outbound && $transport->configured($channel) => [
                    'badge' => 'Configured', 'tone' => 'success', 'detail' => 'Requires employee consent',
                ],
                default => ['badge' => 'Setup pending', 'tone' => 'warning'],
            };
        }
        $canLinkStripe = $stripeEnabled && $tenant > 0 && $subscription === null;
        $activeSeats = $tenant > 0 ? $model->activeSeats($tenant) : 0;
        $seatLimit = (int) ($profile['seat_limit'] ?? 0);
        $checkoutUrl = $canLinkStripe ? StripeSubscriptions::checkoutLink($tenant, $stripeLive) : null;
        $billingActions = [];
        if ($canLinkStripe) {
            $billingActions[] = ['label' => 'Link Stripe subscription', 'href' => '#stripe-link', 'editor' => true, 'quiet' => true];
        }
        if ($checkoutUrl !== null) {
            $billingActions[] = ['label' => 'Open Stripe Checkout', 'href' => $checkoutUrl, 'newTab' => true, 'quiet' => true];
        } elseif ($subscription !== null) {
            $billingActions[] = ['label' => 'Open Stripe Dashboard', 'newTab' => true, 'quiet' => true,
                'href' => 'https://dashboard.stripe.com/' . ($stripeLive ? '' : 'test/') . 'subscriptions/' . rawurlencode($subscription['subscription_id'])];
        }
        return $this->page('delivery', compact('tenants', 'tenant', 'profile', 'desired') + [
            'tenantName' => $tenants[$tenant] ?? null,
            'activeFilterCount' => (int) ($requested !== null),
            'planFacts' => [
                'Plan code' => ($profile['plan_code'] ?? '') ?: 'Unassigned',
                'Billing cycle' => TenantDelivery::CYCLES[$profile['billing_cycle'] ?? 'none'],
                'Active employee seats' => $activeSeats . ' / ' . ($seatLimit > 0 ? (string) $seatLimit : 'Unlimited'),
                'Plan enforcement' => empty($profile['enforce_plan'])
                    ? ['badge' => 'Off', 'tone' => 'neutral']
                    : ['badge' => 'On', 'tone' => 'success'],
            ],
            'channels' => TenantDelivery::CHANNELS, 'cycles' => TenantDelivery::CYCLES,
            'deliveryStates' => $deliveryStates,
            'planReady' => $entitlements->ready(),
            'moduleChoices' => TenantEntitlements::MODULES, 'enabledModules' => $entitlements->modules($profile),
            'stripeEnabled' => $stripeEnabled, 'stripeMode' => $stripeLive ? 'Live' : 'Test',
            'stripeStatus' => match (true) {
                ! $stripeEnabled => ['badge' => 'Tracking disabled', 'tone' => 'neutral'],
                $subscription === null => ['badge' => 'Awaiting a subscription link', 'tone' => 'warning'],
                default => ['badge' => ucfirst(str_replace('_', ' ', $subscription['status'])), 'tone' => match ($subscription['status']) {
                    'active', 'trialing' => 'success', 'canceled', 'unpaid', 'incomplete_expired' => 'danger', default => 'warning',
                }],
            },
            'canLinkStripe' => $canLinkStripe,
            'billingActions' => $billingActions,
        ]);
    }

    public function save(int $tenant)
    {
        return $this->change("admin/delivery?tenant=$tenant", function () use ($tenant): string {
            (new TenantDelivery(db_connect()))->save($tenant, $this->request->getPost());
            return 'Tenant delivery profile saved.';
        });
    }

    public function linkStripe(int $tenant)
    {
        return $this->change("admin/delivery?tenant=$tenant", function () use ($tenant): string {
            if (! $this->stripeEnabled()) {
                throw new DomainException('Configure the Stripe webhook and apply the billing migrations before linking a subscription.');
            }
            (new StripeSubscriptions(db_connect()))->link($tenant, $this->request->getPost(), StripeSubscriptions::live());
            return 'Stripe subscription linked. Its status updates when Stripe sends a subscription event.';
        });
    }

    private function stripeEnabled(): bool
    {
        return StripeSubscriptions::webhookSecret() !== null && db_connect()->tableExists('hr_stripe_subscriptions')
            && db_connect()->tableExists('hr_stripe_subscription_events');
    }
}
