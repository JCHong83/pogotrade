<?php

namespace App\Filament\Resources\Users;

use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Everyone with an account. Accounts are created by signing up, not here. */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Directory';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canCreate(): bool
    {
        return false;
    }

    /** Not platform admins, and not someone a company would be left without an owner by. */
    public static function canDelete(Model $record): bool
    {
        return $record instanceof User && ! $record->isPlatformAdmin() && ! $record->isOnlyOwnerOfACompany();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('email')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
            Select::make('role')
                ->label('Platform role')
                ->options([UserRole::Member->value => 'Member', UserRole::PlatformAdmin->value => 'Platform admin'])
                ->required()
                ->helperText('Platform admins can open this dashboard.'),
            Select::make('locale')
                ->label('Language')
                ->options(array_combine(config('app.supported_locales'), config('app.supported_locales')))
                ->required()
                ->helperText('Emails are sent in this language.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->copyable(),
                IconColumn::make('email_verified_at')->label('Verified')->boolean(),
                TextColumn::make('role')->badge()->formatStateUsing(fn (UserRole $state) => $state === UserRole::PlatformAdmin ? 'Platform admin' : 'Member'),
                TextColumn::make('locale')->label('Language'),
                TextColumn::make('companies_count')->counts('companies')->label('Companies')->sortable(),
                TextColumn::make('created_at')->label('Signed up')->since()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('role')->options([UserRole::Member->value => 'Member', UserRole::PlatformAdmin->value => 'Platform admin']),
                TernaryFilter::make('email_verified_at')->label('Email verified')->nullable(),
                SelectFilter::make('locale')->label('Language')->options(array_combine(config('app.supported_locales'), config('app.supported_locales'))),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
