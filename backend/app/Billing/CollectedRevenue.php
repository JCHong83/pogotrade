<?php

namespace App\Billing;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Cashier;
use Stripe\Charge;
use Stripe\Exception\ApiErrorException;

/**
 * Money collected through Stripe in the current calendar year, for watching
 * the limits of the flat-rate scheme (config plans.flat_rate_limits). The
 * scheme counts revenue when it is collected, so this adds up successful
 * payments made this year, less what was refunded of them.
 */
class CollectedRevenue
{
    private const CACHE_KEY = 'billing:collected-revenue';

    /** Cents collected so far this year, or null when Stripe isn't set up or couldn't be reached. */
    public function thisYear(): ?int
    {
        if (! config('cashier.secret')) {
            return null;
        }

        $year = now()->year;

        // A failed call returns null, which isn't cached: the next visit tries again.
        return Cache::remember(self::CACHE_KEY.":{$year}", now()->addHour(), function () {
            try {
                $charges = Cashier::stripe()->charges->all([
                    'created' => ['gte' => now()->startOfYear()->timestamp],
                    'limit' => 100,
                ]);

                return self::sum($charges->autoPagingIterator());
            } catch (ApiErrorException $e) {
                Log::warning('Could not read this year\'s payments from Stripe', ['error' => $e->getMessage()]);

                return null;
            }
        });
    }

    /**
     * Successful payments in euros, net of refunds.
     *
     * @param  iterable<Charge|object>  $charges
     */
    public static function sum(iterable $charges): int
    {
        $total = 0;
        foreach ($charges as $charge) {
            if ($charge->status === 'succeeded' && $charge->paid && $charge->currency === 'eur') {
                $total += (int) $charge->amount_captured - (int) $charge->amount_refunded;
            }
        }

        return $total;
    }

    /** Where the year is heading at the current pace, or null in its first month (too early to tell). */
    public static function projection(int $collected): ?int
    {
        $day = now()->dayOfYear;

        return $day < 30 ? null : (int) round($collected / $day * (now()->isLeapYear() ? 366 : 365));
    }

    /**
     * How close the year is to the flat-rate limits: a dashboard colour and what it means.
     *
     * @return array{color: string|null, message: string}
     */
    public static function assess(int $collected, ?int $projected): array
    {
        $nextYear = (int) config('plans.flat_rate_limits.next_year');
        $immediate = (int) config('plans.flat_rate_limits.immediate');
        $euros = fn (int $cents) => Revenue::format($cents);

        return match (true) {
            $collected >= $immediate => ['color' => 'danger', 'message' => "Above {$euros($immediate)}: the flat-rate scheme has ended and VAT applies. Talk to your accountant now."],
            $collected >= $immediate * 0.9 => ['color' => 'danger', 'message' => "Close to {$euros($immediate)}: above it the flat-rate scheme ends at once and VAT applies from that invoice."],
            $collected >= $nextYear => ['color' => 'danger', 'message' => "Above {$euros($nextYear)}: the flat-rate scheme ends next year. Above {$euros($immediate)} it ends at once."],
            $collected >= $nextYear * 0.8 => ['color' => 'warning', 'message' => "Nearing {$euros($nextYear)}: above it the flat-rate scheme ends next year. Talk to your accountant."],
            $projected !== null && $projected >= $nextYear => ['color' => 'warning', 'message' => "At this pace the year passes {$euros($nextYear)}, which ends the flat-rate scheme next year."],
            default => ['color' => null, 'message' => "Below the {$euros($nextYear)} limit of the flat-rate scheme."],
        };
    }
}
