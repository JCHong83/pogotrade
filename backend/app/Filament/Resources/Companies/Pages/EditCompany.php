<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Companies\CompanyRemover;
use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Company;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCompany extends EditRecord
{
    protected static string $resource = CompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription('The company is deleted with its products, team memberships, conversations and claims; a Pro subscription is cancelled at once. This can\'t be undone.')
                // Same as the owner deleting it: cancels the subscription and removes the images too.
                ->using(function (Company $record, CompanyRemover $remover) {
                    $remover->delete($record);

                    return true;
                }),
        ];
    }
}
