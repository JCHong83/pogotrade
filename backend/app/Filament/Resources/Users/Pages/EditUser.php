<?php

namespace App\Filament\Resources\Users\Pages;

use App\Account\AccountService;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription('The account is deleted with its team memberships, sessions and invitations. Companies and their messages stay.')
                // Same as the user deleting their own account (sessions, invitations to their email).
                ->using(function (User $record, AccountService $account) {
                    $account->delete($record);

                    return true;
                }),
        ];
    }
}
