<?php

namespace App\Filament\Resources\RemovalRequests\Pages;

use App\Filament\Resources\RemovalRequests\RemovalRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListRemovalRequests extends ListRecords
{
    protected static string $resource = RemovalRequestResource::class;
}
