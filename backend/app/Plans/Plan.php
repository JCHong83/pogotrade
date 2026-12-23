<?php

namespace App\Plans;

use App\Models\Company;

/**
 * A company's subscription plan and its limits (config/plans.php). Every
 * company is on the free plan until subscriptions arrive.
 */
final class Plan
{
    /** @param  array<string, int|null>  $limits */
    private function __construct(public readonly string $key, private readonly array $limits) {}

    public static function for(Company $company): self
    {
        $key = (string) config('plans.default');

        return new self($key, config("plans.plans.{$key}"));
    }

    /** The limit for a feature, or null when unlimited. */
    public function limit(string $feature): ?int
    {
        return $this->limits[$feature] ?? null;
    }

    /** @return array<string, int|null> */
    public function limits(): array
    {
        return $this->limits;
    }
}
