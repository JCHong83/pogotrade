<?php

namespace App\Filament\Resources\CompanyClaims;

use App\Claims\ClaimService;
use App\Enums\ClaimMethod;
use App\Enums\ClaimStatus;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\CompanyClaims\Pages\ListCompanyClaims;
use App\Models\CompanyClaim;
use App\Models\User;
use App\Support\Domain;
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
 * email domain. Same decisions as `php artisan claims:review`, plus sending the
 * claimant's company email a link that approves the claim, and the documents
 * of claims made without a company domain.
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
            TextEntry::make('first_name')->label('First name')->placeholder('—'),
            TextEntry::make('last_name')->label('Last name')->placeholder('—'),
            TextEntry::make('user.email')->label('Account email')->copyable(),
            TextEntry::make('user.name')->label('Account name'),
            TextEntry::make('method')->badge(),
            TextEntry::make('status')->badge(),
            TextEntry::make('message')->label('Role at the company')->columnSpanFull()->placeholder('—'),

            TextEntry::make('company_email')->label('Company email')->copyable()->placeholder('—')
                ->helperText(fn (CompanyClaim $record) => self::emailDomainNote($record)),
            TextEntry::make('company_email_status')->label('Company email check')
                ->state(fn (CompanyClaim $record) => match (true) {
                    $record->company_email_verified_at !== null => 'Confirmed '.$record->company_email_verified_at->toDayDateTimeString(),
                    $record->company_email_sent_at !== null => 'Link sent '.$record->company_email_sent_at->diffForHumans().', not opened yet',
                    default => 'Not sent',
                })
                ->visible(fn (CompanyClaim $record) => $record->company_email !== null),

            TextEntry::make('vat_number')->label('VAT number')->copyable()
                ->visible(fn (CompanyClaim $record) => $record->method === ClaimMethod::Documents),
            TextEntry::make('registration_number')->label('Registration number')->copyable()
                ->visible(fn (CompanyClaim $record) => $record->method === ClaimMethod::Documents),
            TextEntry::make('company.registration_number')->label('Registration number on file')->placeholder('—')
                ->visible(fn (CompanyClaim $record) => $record->method === ClaimMethod::Documents),
            TextEntry::make('documents')->label('Documents')
                ->state(fn (CompanyClaim $record) => $record->hasDocuments()
                    ? 'Registry extract and ID: use the download buttons below'
                    : 'Deleted after the decision')
                ->visible(fn (CompanyClaim $record) => $record->method === ClaimMethod::Documents),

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
                TextColumn::make('user.email')->label('Claimant')->searchable()
                    ->description(fn (CompanyClaim $record) => $record->claimantName() ?: $record->user->name),
                TextColumn::make('method')->badge(),
                TextColumn::make('company_email')->label('Company email')->placeholder('—')->toggleable()
                    ->description(fn (CompanyClaim $record) => $record->company_email_verified_at ? 'confirmed' : ($record->company_email_sent_at ? 'link sent' : null)),
                TextColumn::make('message')->label('Role')->limit(60)->toggleable(),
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
                SelectFilter::make('method')->options([
                    ClaimMethod::EmailDomain->value => 'Email domain',
                    ClaimMethod::Review->value => 'Review',
                    ClaimMethod::Documents->value => 'Documents',
                ]),
            ])
            ->recordActions([
                ViewAction::make()->extraModalFooterActions(fn () => [
                    self::downloadAction('registration_document', 'Download registry extract'),
                    self::downloadAction('id_document', 'Download ID document'),
                ]),
                self::sendCompanyEmailAction(),
                self::approveAction(),
                self::rejectAction(),
            ]);
    }

    /** Emails the company address a link that approves the claim once opened. */
    public static function sendCompanyEmailAction(): Action
    {
        return Action::make('sendCompanyEmail')
            ->label(fn (CompanyClaim $record) => $record->company_email_sent_at ? 'Resend verification email' : 'Send verification email')
            ->icon('heroicon-o-envelope')
            ->color('info')
            ->visible(fn (CompanyClaim $record) => $record->status === ClaimStatus::Pending && $record->company_email !== null)
            ->requiresConfirmation()
            ->modalDescription(fn (CompanyClaim $record) => "A link goes to {$record->company_email}. Whoever opens it approves the claim, "
                .'so first check that the address belongs to the company.'
                .(($note = self::emailDomainNote($record)) ? " {$note}" : ''))
            ->action(function (CompanyClaim $record, ClaimService $claims) {
                $claims->sendCompanyEmailVerification($record);
                Notification::make()->title('Verification email sent')->success()->send();
            });
    }

    private static function downloadAction(string $field, string $label): Action
    {
        return Action::make("download_{$field}")
            ->label($label)
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->visible(fn (CompanyClaim $record) => $record->getAttribute($field) !== null)
            ->action(function (CompanyClaim $record) use ($field) {
                $path = (string) $record->getAttribute($field);
                $name = str_replace('_', '-', $field)."-claim-{$record->id}.".pathinfo($path, PATHINFO_EXTENSION);

                return CompanyClaim::disk()->download($path, $name);
            });
    }

    /** Whether the company email is on the company's own website domain, as a hint for the reviewer. */
    private static function emailDomainNote(CompanyClaim $record): ?string
    {
        $email = $record->company_email ? Domain::fromEmail($record->company_email) : null;
        if (! $email) {
            return null;
        }
        if (Domain::isShared($email)) {
            return "Careful: {$email} is a shared email provider, anyone can have an address there.";
        }
        foreach ($record->company->ownDomains() as $domain) {
            if (Domain::within($email, $domain)) {
                return "The address is on the company's own domain ({$domain}).";
            }
        }

        return "The address is not on the company's website domain.";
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
