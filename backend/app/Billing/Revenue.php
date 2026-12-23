<?php

namespace App\Billing;

use App\Plans\Plan;
use Illuminate\Support\Collection;
use Laravel\Cashier\Subscription;

/**
 * Subscription figures for the admin dashboard, from the subscriptions Stripe
 * reported and the list prices in config/plans.php: an estimate before VAT
 * and without discounts. Stripe's dashboard has the exact revenue.
 */
class Revenue
{
    /** @return Collection<int, Subscription> subscriptions that currently give a paid plan */
    public static function current(): Collection
    {
        return Subscription::query()->where('type', Plan::SUBSCRIPTION)->get()->filter(fn (Subscription $s) => $s->valid())->values();
    }

    /** Monthly recurring revenue in cents: yearly prices count a twelfth. */
    public static function monthlyRecurring(): int
    {
        return (int) round(self::current()
            ->reject(fn (Subscription $s) => $s->ends_at !== null) // cancelled: not recurring
            ->sum(fn (Subscription $s) => self::monthlyAmount($s->stripe_price)));
    }

    public static function monthlyAmount(?string $stripePrice): float
    {
        foreach (config('plans.plans') as $plan) {
            foreach ($plan['prices'] as $interval => $price) {
                if ($stripePrice && $price['stripe_price'] === $stripePrice) {
                    return $interval === 'year' ? $price['amount'] / 12 : $price['amount'];
                }
            }
        }

        return 0;
    }

    public static function format(int|float $cents): string
    {
        return '€'.number_format($cents / 100, 0, '.', ',');
    }
}
