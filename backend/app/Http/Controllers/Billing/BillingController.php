<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Plans\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Laravel\Cashier\Invoice;
use Stripe\Exception\ApiErrorException;

/**
 * A company's subscription: its owners subscribe through Stripe Checkout and
 * manage payment details, cancellation and invoices in Stripe's billing
 * portal. Plan changes arrive through Stripe's webhooks.
 */
class BillingController extends Controller
{
    /** Stripe keys and the Pro prices are set (see .env.example). */
    public static function configured(): bool
    {
        return config('cashier.secret')
            && Plan::named('pro')->stripePrice('month')
            && Plan::named('pro')->stripePrice('year');
    }

    public function show(Company $company): JsonResponse
    {
        Gate::authorize('billing', $company);

        $plan = Plan::for($company);
        $subscription = $company->subscription(Plan::SUBSCRIPTION);
        $current = $subscription?->valid() ? $subscription : null;

        return response()->json(['data' => [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'plan' => $plan->key,
            'available' => self::configured(),
            'subscription' => $current ? [
                'status' => $current->stripe_status,
                'interval' => Plan::intervalForPrice($current->stripe_price),
                'past_due' => $current->pastDue(),
                // Cancelled: Pro until this date, then free.
                'ends_at' => $current->ends_at,
            ] : null,
            'payment_method' => $company->pm_type ? ['type' => $company->pm_type, 'last4' => $company->pm_last_four] : null,
            'invoices' => $this->invoices($company),
        ]]);
    }

    public function checkout(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('billing', $company);
        $data = $request->validate(['interval' => ['required', Rule::in(['month', 'year'])]]);

        abort_unless(self::configured(), 503, __('api.billing_unavailable'));
        if (Plan::for($company)->isPaid()) {
            return response()->json(['message' => __('api.billing_already_subscribed')], 409);
        }

        /** @var User $user */
        $user = $request->user();
        $back = $this->billingUrl($company, $user);

        $checkout = $company->newSubscription(Plan::SUBSCRIPTION, (string) Plan::named('pro')->stripePrice($data['interval']))
            ->allowPromotionCodes()
            ->collectTaxIds()
            ->checkout([
                'success_url' => "{$back}?checkout=success",
                'cancel_url' => "{$back}?checkout=cancelled",
                'locale' => $user->locale,
            ], [
                'email' => $user->email,
                'preferred_locales' => [$user->locale],
            ]);

        return response()->json(['data' => ['url' => $checkout->asStripeCheckoutSession()->url]]);
    }

    /** Stripe's billing portal: payment method, billing details, invoices, cancellation. */
    public function portal(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('billing', $company);
        abort_unless(self::configured() && $company->hasStripeId(), 404);

        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => ['url' => $company->billingPortalUrl($this->billingUrl($company, $user))]]);
    }

    private function billingUrl(Company $company, User $user): string
    {
        return rtrim((string) config('app.frontend_url'), '/')."/{$user->locale}/manage/companies/{$company->id}/billing";
    }

    /** @return list<array<string, mixed>> */
    private function invoices(Company $company): array
    {
        if (! self::configured() || ! $company->hasStripeId()) {
            return [];
        }

        try {
            $invoices = [];
            foreach ($company->invoices()->take(12) as $invoice) {
                /** @var Invoice $invoice */
                $stripe = $invoice->asStripeInvoice();
                $invoices[] = [
                    'id' => $stripe->id,
                    'number' => $stripe->number,
                    'date' => $invoice->date()->toIso8601String(),
                    'total' => $invoice->rawTotal(),
                    'currency' => $stripe->currency,
                    'status' => $stripe->status,
                    'url' => $stripe->hosted_invoice_url,
                    'pdf' => $stripe->invoice_pdf,
                ];
            }

            return $invoices;
        } catch (ApiErrorException $e) {
            Log::warning('Could not list Stripe invoices', ['company' => $company->id, 'error' => $e->getMessage()]);

            return [];
        }
    }
}
