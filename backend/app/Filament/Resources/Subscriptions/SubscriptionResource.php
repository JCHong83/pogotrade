<?php

namespace App\Filament\Resources\Subscriptions;

use App\Billing\Revenue;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Plans\Plan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Laravel\Cashier\Subscription;
use UnitEnum;

/**
 * Pro subscriptions as Stripe reported them (read-only: changes go through
 * Stripe's dashboard or the company's billing page).
 */
class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('owner'))
            ->columns([
                TextColumn::make('owner.name')->label('Company')->searchable(),
                TextColumn::make('plan')->state(fn (Subscription $record) => ucfirst((string) Plan::keyForPrice((string) $record->stripe_price)))->badge(),
                TextColumn::make('interval')->state(fn (Subscription $record) => Plan::intervalForPrice((string) $record->stripe_price) === 'year' ? 'Yearly' : 'Monthly'),
                TextColumn::make('stripe_status')->label('Status')->badge()->color(fn (string $state) => match ($state) {
                    'active', 'trialing' => 'success',
                    'past_due', 'incomplete' => 'warning',
                    default => 'gray',
                }),
                TextColumn::make('monthly')->label('Monthly value')->state(fn (Subscription $record) => Revenue::format(Revenue::monthlyAmount($record->stripe_price))),
                TextColumn::make('created_at')->label('Started')->date()->sortable(),
                TextColumn::make('ends_at')->label('Ends')->date()->placeholder('Renews')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('stripe_status')->label('Status')->options([
                    'active' => 'Active', 'trialing' => 'Trialing', 'past_due' => 'Past due',
                    'incomplete' => 'Incomplete', 'canceled' => 'Canceled', 'unpaid' => 'Unpaid',
                ]),
                TernaryFilter::make('ends_at')->label('Cancelled (ending)')->nullable(),
            ])
            ->recordActions([
                Action::make('company')->icon('heroicon-o-building-office-2')->color('gray')
                    ->url(fn (Subscription $record) => CompanyResource::getUrl('view', ['record' => $record->company_id])),
                Action::make('stripe')->label('Stripe')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (Subscription $record) => "https://dashboard.stripe.com/subscriptions/{$record->stripe_id}", true),
            ]);
    }

    public static function getWidgets(): array
    {
        return [SubscriptionStats::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListSubscriptions::route('/')];
    }
}
