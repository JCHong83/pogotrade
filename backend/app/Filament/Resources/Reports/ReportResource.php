<?php

namespace App\Filament\Resources\Reports;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Reports\Pages\ListReports;
use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use App\Moderation\Moderation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Companies reported by others from a conversation: the moderation queue. */
class ReportResource extends Resource
{
    protected static ?string $model = Report::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = 'Review';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $open = Report::where('status', ReportStatus::Open)->count();

        return $open ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Report')->columns(2)->schema([
                TextEntry::make('reported.name')->label('Reported company')
                    ->url(fn (Report $record) => CompanyResource::getUrl('view', ['record' => $record->reported_company_id])),
                TextEntry::make('reporter.name')->label('Reported by')
                    ->url(fn (Report $record) => CompanyResource::getUrl('view', ['record' => $record->reporter_company_id])),
                TextEntry::make('reason')->badge(),
                TextEntry::make('status')->badge(),
                TextEntry::make('details')->columnSpanFull()->placeholder('—'),
                TextEntry::make('created_at')->dateTime(),
                TextEntry::make('reviewer.name')->label('Reviewed by')->placeholder('—'),
                TextEntry::make('resolution')->label('Note')->columnSpanFull()->placeholder('—'),
            ]),
            // The thread as both sides see it (newest last, the last 50 messages).
            Section::make('Conversation')->schema([
                RepeatableEntry::make('thread')
                    ->hiddenLabel()
                    ->state(fn (Report $record) => $record->conversation?->messages()->with(['company', 'attachments'])->latest('id')->limit(50)->get()->reverse()->values() ?? [])
                    ->schema([
                        TextEntry::make('company.name')->hiddenLabel()->weight('bold')
                            ->suffix(fn (Message $record) => ' · '.$record->created_at?->format('Y-m-d H:i')),
                        TextEntry::make('body')->hiddenLabel()->placeholder('(attachments only)'),
                        TextEntry::make('attachments.name')->hiddenLabel()->badge()->visible(fn (Message $record) => $record->attachments->isNotEmpty()),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['reported', 'reporter']))
            ->columns([
                TextColumn::make('reported.name')->label('Reported company')->searchable(),
                TextColumn::make('reporter.name')->label('Reported by')->searchable(),
                TextColumn::make('reason')->badge()->color(fn (ReportReason $state) => $state === ReportReason::Fraud ? 'danger' : 'warning'),
                TextColumn::make('details')->limit(60)->toggleable(),
                TextColumn::make('status')->badge()->color(fn (ReportStatus $state) => $state === ReportStatus::Open ? 'warning' : 'gray'),
                TextColumn::make('created_at')->label('Reported')->since()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(ReportStatus::cases())->mapWithKeys(fn ($s) => [$s->value => ucfirst($s->value)]))
                    ->default(ReportStatus::Open->value),
                SelectFilter::make('reason')->options(collect(ReportReason::cases())->mapWithKeys(fn ($s) => [$s->value => ucfirst($s->value)])),
            ])
            ->recordActions([ViewAction::make(), self::suspendAction(), self::resolveAction(), self::dismissAction()]);
    }

    public static function suspendAction(): Action
    {
        return Action::make('suspendCompany')
            ->label('Suspend company')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn (Report $record) => $record->status === ReportStatus::Open && ! $record->reported->isSuspended())
            ->modalDescription('The reported company is hidden from the directory and can\'t write; every open report against it is resolved. Its owners are emailed the reason.')
            ->schema([Textarea::make('reason')->required()->maxLength(2000)->helperText('Sent to the company\'s owners as written.')])
            ->action(function (Report $record, array $data, Moderation $moderation) {
                $moderation->suspendReported($record, self::admin(), $data['reason']);
                Notification::make()->title('Company suspended')->success()->send();
            });
    }

    public static function resolveAction(): Action
    {
        return Action::make('resolve')
            ->icon('heroicon-o-check')
            ->color('success')
            ->visible(fn (Report $record) => $record->status === ReportStatus::Open)
            ->modalDescription('Acted on in another way (e.g. a warning by email). Nobody is notified.')
            ->schema([Textarea::make('note')->maxLength(2000)])
            ->action(function (Report $record, array $data, Moderation $moderation) {
                $moderation->resolve($record, self::admin(), $data['note'] ?? null);
                Notification::make()->title('Report resolved')->success()->send();
            });
    }

    public static function dismissAction(): Action
    {
        return Action::make('dismiss')
            ->icon('heroicon-o-x-mark')
            ->color('gray')
            ->visible(fn (Report $record) => $record->status === ReportStatus::Open)
            ->modalDescription('Nothing to act on. Nobody is notified.')
            ->schema([Textarea::make('note')->maxLength(2000)])
            ->action(function (Report $record, array $data, Moderation $moderation) {
                $moderation->dismiss($record, self::admin(), $data['note'] ?? null);
                Notification::make()->title('Report dismissed')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListReports::route('/')];
    }

    private static function admin(): User
    {
        /** @var User */
        return auth()->user();
    }
}
