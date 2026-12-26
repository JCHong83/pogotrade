<?php

namespace App\Filament\Widgets;

use App\Models\Conversation;

class ContactRequestsChart extends DailyChart
{
    protected static ?int $sort = 4;

    protected ?string $heading = 'Contact requests per day';

    protected function model(): string
    {
        return Conversation::class;
    }

    protected function label(): string
    {
        return 'Contact requests';
    }
}
