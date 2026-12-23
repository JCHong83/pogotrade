<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Company;
use App\Models\User;
use App\Moderation\Moderation;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

/** A company, with the team's decisions: verify, suspend, reinstate. */
class ViewCompany extends ViewRecord
{
    protected static string $resource = CompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('publicPage')
                ->label('Public page')
                ->color('gray')
                ->url(fn (Company $record) => CompanyResource::publicUrl($record), true)
                ->visible(fn (Company $record) => $record->isPublished()),
            self::verifyAction(),
            self::unverifyAction(),
            self::suspendAction(),
            self::reinstateAction(),
            EditAction::make(),
        ];
    }

    public static function verifyAction(): Action
    {
        return Action::make('verify')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (Company $record) => $record->verified_at === null && $record->isClaimed())
            ->requiresConfirmation()
            ->modalDescription('The company gets the verified badge. Its owners are emailed.')
            ->action(function (Company $record, Moderation $moderation) {
                $moderation->verify($record, self::admin());
                Notification::make()->title('Company verified')->success()->send();
            });
    }

    public static function unverifyAction(): Action
    {
        return Action::make('unverify')
            ->label('Remove verification')
            ->color('gray')
            ->visible(fn (Company $record) => $record->verified_at !== null)
            ->requiresConfirmation()
            ->action(function (Company $record, Moderation $moderation) {
                $moderation->unverify($record);
                Notification::make()->title('Verification removed')->success()->send();
            });
    }

    public static function suspendAction(): Action
    {
        return Action::make('suspend')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn (Company $record) => ! $record->isSuspended())
            ->modalDescription('The company is hidden from the directory and can\'t send contact requests or messages; requests it sent that are still waiting are withdrawn. Its owners are emailed the reason.')
            ->schema([
                Textarea::make('reason')->required()->maxLength(2000)->helperText('Sent to the owners as written.'),
            ])
            ->action(function (Company $record, array $data, Moderation $moderation) {
                $moderation->suspend($record, self::admin(), $data['reason']);
                Notification::make()->title('Company suspended')->success()->send();
            });
    }

    public static function reinstateAction(): Action
    {
        return Action::make('reinstate')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('warning')
            ->visible(fn (Company $record) => $record->isSuspended())
            ->requiresConfirmation()
            ->modalDescription('The company can publish its profile and write again. Its owners are emailed.')
            ->action(function (Company $record, Moderation $moderation) {
                $moderation->reinstate($record);
                Notification::make()->title('Company reinstated')->success()->send();
            });
    }

    private static function admin(): User
    {
        /** @var User */
        return auth()->user();
    }
}
