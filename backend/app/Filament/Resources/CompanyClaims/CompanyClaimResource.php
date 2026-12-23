<?php

namespace App\Filament\Resources\CompanyClaims;

use App\Claims\ClaimService;
use App\Enums\ClaimMethod;
use App\Enums\ClaimStatus;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\CompanyClaims\Pages\ListCompanyClaims;
use App\Models\CompanyClaim;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Requests to take over an imported company that couldn't be confirmed by
 * email domain. Same decisions as `php artisan claims:review`.
 */
class CompanyClaimResource extends Resource
{
    protected static ?string $model = CompanyClaim::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandRaised;

    protected static string|UnitEnum|null $navigationGroup = 'Review';

    protected static ?string $navigationLabel = 'Claims';

    protected static ?string $modelLabel = 'claim';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = CompanyClaim::where('status', ClaimStatus::Pending)->count();

        return $pending ? (string) $pending : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('company.name')->label('Company')
                ->url(fn (CompanyClaim $record) => CompanyResource::getUrl('view', ['record' => $record->company_id])),
            TextEntry::make('company.website')->label('Company website')->placeholder('—'),
            TextEntry::make('user.name')->label('Claimant'),
            TextEntry::make('user.email')->label('Claimant email')->copyable(),
            TextEntry::make('method')->badge(),
            TextEntry::make('status')->badge(),
            TextEntry::make('message')->columnSpanFull()->placeholder('—'),
            TextEntry::make('created_at')->dateTime(),
            TextEntry::make('reviewed_at')->dateTime()->placeholder('—'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['company', 'user']))
            ->columns([
                TextColumn::make('company.name')->label('Company')->searchable()->description(fn (CompanyClaim $record) => $record->company->website_domain),
                TextColumn::make('user.email')->label('Claimant')->searchable()->description(fn (CompanyClaim $record) => $record->user->name),
                TextColumn::make('method')->badge(),
                TextColumn::make('message')->limit(60)->toggleable(),
                TextColumn::make('status')->badge()->color(fn (ClaimStatus $state) => match ($state) {
                    ClaimStatus::Pending => 'warning',
                    ClaimStatus::Approved => 'success',
                    ClaimStatus::Rejected => 'gray',
                }),
                TextColumn::make('created_at')->label('Requested')->since()->sortable(),
            ])
            ->defaultSort('created_at')
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(ClaimStatus::cases())->mapWithKeys(fn ($s) => [$s->value => ucfirst($s->value)]))
                    ->default(ClaimStatus::Pending->value),
                SelectFilter::make('method')->options([ClaimMethod::EmailDomain->value => 'Email domain', ClaimMethod::Review->value => 'Review']),
            ])
            ->recordActions([ViewAction::make(), self::approveAction(), self::rejectAction()]);
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')
            ->icon('heroicon-o-check')
            ->color('success')
            ->visible(fn (CompanyClaim $record) => $record->status === ClaimStatus::Pending)
            ->requiresConfirmation()
            ->modalDescription('The claimant becomes the company\'s owner; other pending claims for it are declined. Everyone is emailed.')
            ->action(function (CompanyClaim $record, ClaimService $claims) {
                try {
                    $claims->approve($record, self::admin());
                    Notification::make()->title('Claim approved')->success()->send();
                } catch (ValidationException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')
            ->icon('heroicon-o-x-mark')
            ->color('danger')
            ->visible(fn (CompanyClaim $record) => $record->status === ClaimStatus::Pending)
            ->requiresConfirmation()
            ->modalDescription('The claimant is emailed that the claim was declined.')
            ->action(function (CompanyClaim $record, ClaimService $claims) {
                $claims->reject($record, self::admin());
                Notification::make()->title('Claim rejected')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListCompanyClaims::route('/')];
    }

    private static function admin(): User
    {
        /** @var User */
        return auth()->user();
    }
}
