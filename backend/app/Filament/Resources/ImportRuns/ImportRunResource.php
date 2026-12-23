<?php

namespace App\Filament\Resources\ImportRuns;

use App\Enums\ImportRunStatus;
use App\Filament\Resources\ImportRuns\Pages\ListImportRuns;
use App\Models\ImportRun;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Runs of `php artisan companies:import` (read-only: imports are started from the terminal). */
class ImportRunResource extends Resource
{
    protected static ?string $model = ImportRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Imports';

    protected static ?string $modelLabel = 'import run';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Run')->columns(3)->schema([
                TextEntry::make('source'),
                TextEntry::make('file'),
                TextEntry::make('status')->badge(),
                IconEntry::make('dry_run')->boolean(),
                IconEntry::make('translate')->boolean(),
                TextEntry::make('started_at')->dateTime(),
                TextEntry::make('finished_at')->dateTime()->placeholder('—'),
                TextEntry::make('error_file')->placeholder('—')->columnSpan(2),
                TextEntry::make('failure')->columnSpanFull()->visible(fn (ImportRun $record) => filled($record->failure)),
            ]),
            Section::make('Counts')->schema([
                KeyValueEntry::make('counts')->hiddenLabel()->keyLabel('Outcome')->valueLabel('Records'),
            ]),
            Section::make('Invalid records')
                ->description('The first 50; all of them are in the error file.')
                ->visible(fn (ImportRun $record) => ! empty($record->errors))
                ->schema([
                    RepeatableEntry::make('errors')->hiddenLabel()->schema([
                        TextEntry::make('line'),
                        TextEntry::make('errors')->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state, JSON_UNESCAPED_UNICODE) : (string) $state),
                    ])->columns(2),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $count = fn (string $key) => TextColumn::make("counts.{$key}")->numeric()->placeholder('—');

        return $table
            ->columns([
                TextColumn::make('started_at')->label('Started')->dateTime()->sortable(),
                TextColumn::make('source')->searchable(),
                TextColumn::make('file')->toggleable(),
                TextColumn::make('status')->badge()->color(fn (ImportRunStatus $state) => match ($state) {
                    ImportRunStatus::Completed => 'success',
                    ImportRunStatus::Failed => 'danger',
                    ImportRunStatus::Running => 'warning',
                }),
                IconColumn::make('dry_run')->boolean(),
                $count('created')->label('Created'),
                $count('updated')->label('Updated'),
                $count('unchanged')->label('Unchanged'),
                $count('skipped_claimed')->label('Claimed (kept)'),
                $count('suppressed')->label('Removed on request')->toggleable(isToggledHiddenByDefault: true),
                $count('invalid')->label('Invalid')->color(fn ($state) => $state ? 'danger' : null),
            ])
            ->defaultSort('started_at', 'desc')
            ->filters([
                SelectFilter::make('source')->options(fn () => ImportRun::query()->distinct()->orderBy('source')->pluck('source', 'source')->all()),
                SelectFilter::make('status')->options(collect(ImportRunStatus::cases())->mapWithKeys(fn ($s) => [$s->value => ucfirst($s->value)])),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListImportRuns::route('/')];
    }
}
