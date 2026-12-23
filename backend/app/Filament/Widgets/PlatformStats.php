<?php

namespace App\Filament\Widgets;

use App\Billing\Revenue;
use App\Enums\ClaimStatus;
use App\Enums\RemovalStatus;
use App\Enums\ReportStatus;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\Conversation;
use App\Models\RemovalRequest;
use App\Models\Report;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Headline numbers for the platform: people, companies, contacts, revenue and what waits for review. */
class PlatformStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $since = now()->subDays(30);
        $before = now()->subDays(60);

        $requests = Conversation::where('created_at', '>=', $since)->count();
        $previousRequests = Conversation::whereBetween('created_at', [$before, $since])->count();
        $current = Revenue::current();
        $waiting = CompanyClaim::where('status', ClaimStatus::Pending)->count() + Report::where('status', ReportStatus::Open)->count()
            + RemovalRequest::where('status', RemovalStatus::Pending)->count();

        return [
            Stat::make('Users', number_format(User::count()))
                ->description(number_format(User::where('created_at', '>=', $since)->count()).' signed up in the last 30 days'),
            Stat::make('Companies', number_format(Company::count()))
                ->description(number_format(Company::whereNotNull('claimed_at')->count()).' claimed · '.number_format(Company::published()->count()).' public'),
            Stat::make('Contact requests (30 days)', number_format($requests))
                ->description($previousRequests ? sprintf('%+d%% vs. the 30 days before', round(($requests - $previousRequests) / $previousRequests * 100)) : 'None in the 30 days before'),
            Stat::make('Pro subscriptions', number_format($current->count()))
                ->description('Est. '.Revenue::format(Revenue::monthlyRecurring()).' monthly recurring revenue'),
            Stat::make('Waiting for review', number_format($waiting))
                ->description('Claims, reports and removal requests')
                ->color($waiting ? 'warning' : null),
        ];
    }
}
