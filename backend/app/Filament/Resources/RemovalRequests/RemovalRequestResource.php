<?php

namespace App\Filament\Resources\RemovalRequests;

use App\Enums\RemovalStatus;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\RemovalRequests\Pages\ListRemovalRequests;
use App\Models\RemovalRequest;
use App\Models\User;
use App\Moderation\Removals;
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
use UnitEnum;

/** Requests from the public to take down an unclaimed listing (GDPR / PIPA objections). */
class RemovalRequestResource extends Resource
{
    protected static ?string $model = RemovalRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrash;

    protected static string|UnitEnum|null $navigationGroup = 'Review';

    protected static ?string $navigationLabel = 'Removal requests';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = RemovalRequest::where('status', RemovalStatus::Pending)->count();

        return $pending ? (string) $pending : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('company_name')->label('Company')
                ->url(fn (RemovalRequest $record) => $record->company_id ? CompanyResource::getUrl('view', ['record' => $record->company_id]) : null),
            TextEntry::make('company.website')->label('Company website')->placeholder('—'),
            TextEntry::make('name')->label('Requested by'),
            TextEntry::make('email')->copyable(),
            TextEntry::make('relationship')->badge(),
            TextEntry::make('locale')->label('Language'),
            TextEntry::make('reason')->columnSpanFull(),
            TextEntry::make('status')->badge(),
            TextEntry::make('created_at')->dateTime(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('company_name')->label('Company')->searchable(),
                TextColumn::make('email')->label('Requested by')->searchable()->description(fn (RemovalRequest $record) => $record->name),
                TextColumn::make('relationship')->badge(),
                TextColumn::make('reason')->limit(60)->toggleable(),
                TextColumn::make('status')->badge()->color(fn (RemovalStatus $state) => match ($state) {
                    RemovalStatus::Unconfirmed => 'gray',
                    RemovalStatus::Pending => 'warning',
                    RemovalStatus::Removed => 'success',
                    RemovalStatus::Rejected => 'gray',
                }),
                TextColumn::make('created_at')->label('Requested')->since()->sortable(),
            ])
            ->defaultSort('created_at')
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(RemovalStatus::cases())->mapWithKeys(fn ($s) => [$s->value => ucfirst($s->value)]))
                    ->default(RemovalStatus::Pending->value),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('remove')
                    ->label('Remove listing')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (RemovalRequest $record) => $record->status === RemovalStatus::Pending)
                    ->requiresConfirmation()
                    ->modalDescription('The listing is deleted and later imports skip it. The requester is emailed. If the company has been claimed since, it is kept: its team decides.')
                    ->action(function (RemovalRequest $record, Removals $removals) {
                        if (! $removals->approve($record, self::admin())) {
                            Notification::make()->title('Claimed since the request: kept')
                                ->body('Its team now controls the profile. Reject the request, or contact the company.')
                                ->warning()->send();

                            return;
                        }
                        Notification::make()->title('Listing removed')->success()->send();
                    }),
                Action::make('reject')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->visible(fn (RemovalRequest $record) => $record->status === RemovalStatus::Pending)
                    ->requiresConfirmation()
                    ->modalDescription('The listing stays. The requester is emailed that it could not be removed.')
                    ->action(function (RemovalRequest $record, Removals $removals) {
                        $removals->reject($record, self::admin());
                        Notification::make()->title('Request rejected')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRemovalRequests::route('/')];
    }

    private static function admin(): User
    {
        /** @var User */
        return auth()->user();
    }
}
