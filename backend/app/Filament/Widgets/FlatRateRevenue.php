<?php

namespace App\Filament\Widgets;

use App\Billing\CollectedRevenue;
use App\Billing\Revenue;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** This year's collected revenue against the limits of the flat-rate scheme (regime forfettario). */
class FlatRateRevenue extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Flat-rate scheme (regime forfettario)';

    protected function getStats(): array
    {
        $year = now()->year;
        $collected = app(CollectedRevenue::class)->thisYear();

        if ($collected === null) {
            return [
                Stat::make("Collected in {$year}", '—')
                    ->description('Not available: Stripe isn\'t set up, or couldn\'t be reached'),
            ];
        }

        $projected = CollectedRevenue::projection($collected);
        $assessment = CollectedRevenue::assess($collected, $projected);
        $limit = (int) config('plans.flat_rate_limits.next_year');

        return [
            Stat::make("Collected in {$year}", Revenue::format($collected))
                ->description($projected === null ? 'Too early in the year for a projection' : 'On course for '.Revenue::format($projected).' by 31 December')
                ->color($assessment['color']),
            Stat::make('Of the '.Revenue::format($limit).' limit', round($collected / $limit * 100).'%')
                ->description($assessment['message'])
                ->color($assessment['color']),
        ];
    }
}
