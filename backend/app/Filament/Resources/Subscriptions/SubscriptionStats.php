<?php

namespace App\Filament\Resources\Subscriptions;

use App\Billing\Revenue;
use App\Plans\Plan;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Laravel\Cashier\Subscription;

/** Above the subscriptions list: how many, by interval, and the estimated recurring revenue. */
class SubscriptionStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $current = Revenue::current();
        $yearly = $current->filter(fn (Subscription $s) => Plan::intervalForPrice((string) $s->stripe_price) === 'year')->count();
        $mrr = Revenue::monthlyRecurring();

        return [
            Stat::make('Paying companies', number_format($current->count()))
                ->description(($current->count() - $yearly).' monthly · '.$yearly.' yearly'),
            Stat::make('Est. monthly recurring revenue', Revenue::format($mrr))
                ->description('Est. '.Revenue::format($mrr * 12).' a year, list prices before VAT'),
            Stat::make('Past due', number_format($current->where('stripe_status', 'past_due')->count()))
                ->description('Still Pro while Stripe retries the payment'),
            Stat::make('Cancelling', number_format($current->whereNotNull('ends_at')->count()))
                ->description('Pro until the end of the paid period'),
        ];
    }
}
