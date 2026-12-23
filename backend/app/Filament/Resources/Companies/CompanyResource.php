<?php

namespace App\Filament\Resources\Companies;

use App\Enums\CompanyOrigin;
use App\Enums\CompanySize;
use App\Enums\CompanyStatus;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\Companies\RelationManagers\MembersRelationManager;
use App\Filament\Resources\Companies\RelationManagers\ProductsRelationManager;
use App\Models\Company;
use App\Plans\Plan;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Every company, imported or registered. The team edits the basic details
 * here; texts and translations are the company's own (its editor).
 */
class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Directory';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    // CompanyPolicy is about a company's own team; the panel is for platform admins only.
    protected static bool $shouldSkipAuthorization = true;

    public static function canCreate(): bool
    {
        return false;
    }

    /** @return array<string, string> */
    public static function sectorOptions(): array
    {
        /** @var list<string> $sectors */
        $sectors = config('taxonomy.sectors');

        return collect($sectors)->mapWithKeys(fn (string $s) => [$s => (string) __("taxonomy.sectors.{$s}", [], 'en')])->all();
    }

    /** @return array<string, string> */
    public static function countryOptions(): array
    {
        /** @var list<string> $countries */
        $countries = config('taxonomy.countries');

        return array_combine($countries, $countries);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Company')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(255),
                Select::make('country')->options(self::countryOptions())->required()->searchable(),
                Select::make('sector')->options(self::sectorOptions())->required()->searchable(),
                Select::make('size')->options(collect(CompanySize::cases())->mapWithKeys(fn ($s) => [$s->value => $s->value])),
                TextInput::make('founded_year')->numeric()->minValue(1800)->maxValue((int) date('Y')),
                TextInput::make('registration_number')->maxLength(64),
            ]),
            Section::make('Contact')->columns(2)->schema([
                TextInput::make('website')->url()->maxLength(255),
                TextInput::make('email')->email()->maxLength(255),
                TextInput::make('phone')->maxLength(64),
                TextInput::make('city')->maxLength(255),
                TextInput::make('address')->maxLength(255)->columnSpanFull(),
                Toggle::make('show_contact')->label('Email and phone on the public profile (claimed companies)'),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Moderation')
                ->visible(fn (Company $record) => $record->isSuspended())
                ->schema([
                    TextEntry::make('suspended_at')->label('Suspended')->dateTime(),
                    TextEntry::make('suspension_reason')->label('Reason'),
                ]),
            Section::make('Company')->columns(3)->schema([
                TextEntry::make('name'),
                TextEntry::make('slug')->url(fn (Company $record) => self::publicUrl($record), true),
                TextEntry::make('country'),
                TextEntry::make('sector')->formatStateUsing(fn (string $state) => self::sectorOptions()[$state] ?? $state),
                TextEntry::make('size')->placeholder('—'),
                TextEntry::make('founded_year')->placeholder('—'),
                TextEntry::make('source_locale')->label('Writes in'),
                TextEntry::make('registration_number')->placeholder('—'),
                TextEntry::make('plan')->state(fn (Company $record) => ucfirst(Plan::for($record)->key))->badge(),
            ]),
            Section::make('Status')->columns(3)->schema([
                TextEntry::make('status')->badge(),
                TextEntry::make('published_at')->dateTime()->placeholder('—'),
                IconEntry::make('verified')->state(fn (Company $record) => $record->verified_at !== null)->boolean(),
                TextEntry::make('origin')->badge(),
                TextEntry::make('import_source')->placeholder('—'),
                TextEntry::make('claimed_at')->dateTime()->placeholder('Not claimed'),
                TextEntry::make('completeness')->state(fn (Company $record) => $record->completeness().'%'),
                TextEntry::make('created_at')->dateTime(),
            ]),
            Section::make('Contact')->columns(3)->collapsed()->schema([
                TextEntry::make('website')->url(fn (Company $record) => $record->website, true)->placeholder('—'),
                TextEntry::make('email')->placeholder('—'),
                TextEntry::make('phone')->placeholder('—'),
                TextEntry::make('city')->placeholder('—'),
                TextEntry::make('address')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(['name', 'website_domain', 'slug'])->sortable()->description(fn (Company $record) => $record->website_domain),
                TextColumn::make('country')->sortable(),
                TextColumn::make('sector')->formatStateUsing(fn (string $state) => self::sectorOptions()[$state] ?? $state)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('origin')->badge()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('claimed_at')->label('Claimed')->boolean(),
                TextColumn::make('status')->badge()->color(fn (CompanyStatus $state) => $state === CompanyStatus::Published ? 'success' : 'gray'),
                IconColumn::make('verified_at')->label('Verified')->boolean(),
                IconColumn::make('suspended_at')->label('Suspended')->boolean()->trueColor('danger')->falseIcon(null),
                TextColumn::make('created_at')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('origin')->options(collect(CompanyOrigin::cases())->mapWithKeys(fn ($o) => [$o->value => ucfirst($o->value)])),
                SelectFilter::make('status')->options([CompanyStatus::Draft->value => 'Draft', CompanyStatus::Published->value => 'Published']),
                TernaryFilter::make('claimed_at')->label('Claimed')->nullable(),
                TernaryFilter::make('verified_at')->label('Verified')->nullable(),
                TernaryFilter::make('suspended_at')->label('Suspended')->nullable(),
                SelectFilter::make('country')->options(self::countryOptions())->multiple(),
                SelectFilter::make('sector')->options(self::sectorOptions())->multiple(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [MembersRelationManager::class, ProductsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanies::route('/'),
            'view' => ViewCompany::route('/{record}'),
            'edit' => EditCompany::route('/{record}/edit'),
        ];
    }

    public static function publicUrl(Company $company): string
    {
        return rtrim((string) config('app.frontend_url'), '/')."/en/companies/{$company->slug}";
    }
}
