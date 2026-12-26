<?php

namespace App\Plans;

use App\Models\Company;
use App\Models\User;

/**
 * A company's plan and what it allows (config/plans.php). A company is on a
 * paid plan while its Stripe subscription to one of that plan's prices is
 * valid (active, or past due while Stripe retries the payment, or cancelled
 * but paid until the end of the period); otherwise it is on the free plan.
 */
final class Plan
{
    /** The Cashier subscription type every company subscription uses. */
    public const SUBSCRIPTION = 'default';

    /** @param  array<string, mixed>  $config */
    private function __construct(public readonly string $key, private readonly array $config) {}

    public static function for(Company $company): self
    {
        $subscription = $company->subscription(self::SUBSCRIPTION);

        if ($subscription?->valid() && $subscription->stripe_price) {
            $key = self::keyForPrice($subscription->stripe_price);
            if ($key) {
                return self::named($key);
            }
        }

        return self::named((string) config('plans.default'));
    }

    /** Whether one of the user's companies (not suspended) has a plan allowing the feature. */
    public static function memberAllows(?User $user, string $feature): bool
    {
        return $user !== null && $user->companies()->whereNull('suspended_at')->get()
            ->contains(fn (Company $company) => self::for($company)->allows($feature));
    }

    public static function named(string $key): self
    {
        return new self($key, config("plans.plans.{$key}"));
    }

    /** The plan a Stripe price belongs to. */
    public static function keyForPrice(string $stripePrice): ?string
    {
        foreach (config('plans.plans') as $key => $plan) {
            foreach ($plan['prices'] as $price) {
                if ($price['stripe_price'] && $price['stripe_price'] === $stripePrice) {
                    return $key;
                }
            }
        }

        return null;
    }

    /** The billing interval (month / year) of a Stripe price. */
    public static function intervalForPrice(?string $stripePrice): ?string
    {
        foreach (config('plans.plans') as $plan) {
            foreach ($plan['prices'] as $interval => $price) {
                if ($stripePrice && $price['stripe_price'] === $stripePrice) {
                    return $interval;
                }
            }
        }

        return null;
    }

    public function isPaid(): bool
    {
        return $this->config['prices'] !== [];
    }

    public function allows(string $feature): bool
    {
        return (bool) ($this->config['features'][$feature] ?? false);
    }

    /** The limit for something countable, or null when unlimited. */
    public function limit(string $name): ?int
    {
        return $this->config['limits'][$name] ?? null;
    }

    /** @return array<string, int|null> */
    public function limits(): array
    {
        return $this->config['limits'];
    }

    /** @return array<string, bool> */
    public function features(): array
    {
        return $this->config['features'];
    }

    /** The Stripe price for an interval, if configured. */
    public function stripePrice(string $interval): ?string
    {
        return $this->config['prices'][$interval]['stripe_price'] ?? null;
    }
}
