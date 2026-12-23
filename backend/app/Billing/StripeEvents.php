<?php

namespace App\Billing;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Notifications\BillingMail;
use App\Plans\Plan;
use App\Translation\AutoTranslate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookHandled;
use Laravel\Cashier\Events\WebhookReceived;
use Throwable;

/**
 * What happens on our side when Stripe reports a billing change. Cashier's
 * webhook controller keeps the subscription rows in sync (so the plan is
 * always read from them); this tells the company's owners and starts the
 * paid features. Receipts for renewals are emailed by Stripe itself.
 *
 * Stripe delivers an event again when it isn't sure we got it, so each event
 * is acted on once: no second email, no second translation of everything.
 */
class StripeEvents
{
    /** Stripe retries an event for up to three days. */
    private const REMEMBER_DAYS = 4;

    public function handle(WebhookHandled|WebhookReceived $event): void
    {
        $type = $event->payload['type'] ?? null;
        $object = $event->payload['data']['object'] ?? [];

        // Subscription events once Cashier stored them; invoice events (which Cashier doesn't handle) on arrival.
        $kind = match (true) {
            $event instanceof WebhookHandled && $type === 'customer.subscription.created' => $this->becameActive($object, null) ? BillingMail::ACTIVATED : null,
            $event instanceof WebhookHandled && $type === 'customer.subscription.updated' => $this->becameActive($object, $event->payload['data']['previous_attributes'] ?? []) ? BillingMail::ACTIVATED : null,
            $event instanceof WebhookHandled && $type === 'customer.subscription.deleted' => BillingMail::ENDED,
            $event instanceof WebhookReceived && $type === 'invoice.payment_failed' => BillingMail::PAYMENT_FAILED,
            default => null,
        };

        $company = $kind ? Cashier::findBillable($object['customer'] ?? null) : null;
        if (! $company instanceof Company) {
            return;
        }

        $seen = 'stripe-event:'.($event->payload['id'] ?? sha1(serialize($event->payload)));
        if (! Cache::add($seen, true, now()->addDays(self::REMEMBER_DAYS))) {
            return; // delivered before and already acted on
        }

        try {
            if ($kind === BillingMail::ACTIVATED && Plan::for($company)->allows('translation')) {
                AutoTranslate::everything($company);
            }

            $owners = $company->members()->wherePivot('role', CompanyRole::Owner->value)->get();
            Notification::send($owners, new BillingMail($company, $kind));
        } catch (Throwable $e) {
            Cache::forget($seen); // Stripe sends it again, and then it's handled
            throw $e;
        }
    }

    /**
     * A subscription that is now paid for and wasn't before: created active,
     * or completed after a payment that needed confirmation.
     *
     * @param  array<string, mixed>  $subscription
     * @param  array<string, mixed>|null  $previous  changed attributes (null for a new subscription)
     */
    private function becameActive(array $subscription, ?array $previous): bool
    {
        $active = in_array($subscription['status'] ?? null, ['active', 'trialing'], true);

        if ($previous === null) {
            return $active;
        }

        return $active && in_array($previous['status'] ?? null, ['incomplete', 'incomplete_expired'], true);
    }
}
