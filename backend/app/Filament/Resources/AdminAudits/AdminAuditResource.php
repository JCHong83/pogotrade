<?php

namespace App\Filament\Resources\AdminAudits;

use App\Filament\Resources\AdminAudits\Pages\ListAdminAudits;
use App\Models\AdminAudit;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** What admins changed (read-only; written by App\Filament\AdminAuditor). */
class AdminAuditResource extends Resource
{
    protected static ?string $model = AdminAudit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Audit log';

    protected static ?string $modelLabel = 'audit entry';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('user.name')->label('Admin')->placeholder('(deleted)'),
                TextColumn::make('action')->badge()->color(fn (string $state) => match ($state) {
                    'deleted' => 'danger',
                    'created' => 'success',
                    default => 'gray',
                }),
                TextColumn::make('subject_type')->label('Record'),
                TextColumn::make('subject_id')->label('ID'),
                TextColumn::make('subject_label')->label('Name')->placeholder('—')->searchable(),
                TextColumn::make('changes')->label('Changes')->placeholder('—')
                    ->formatStateUsing(fn ($state, AdminAudit $record) => $record->changes ? json_encode($record->changes, JSON_UNESCAPED_UNICODE) : null)
                    ->wrap(),
                TextColumn::make('ip_address')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('action')->options(['created' => 'Created', 'updated' => 'Updated', 'deleted' => 'Deleted']),
                SelectFilter::make('subject_type')->label('Record')
                    ->options(fn () => AdminAudit::query()->distinct()->orderBy('subject_type')->pluck('subject_type', 'subject_type')->all()),
                SelectFilter::make('user_id')->label('Admin')->relationship('user', 'name'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAdminAudits::route('/')];
    }
}
