<?php

namespace App\Filament\Widgets;

use App\Models\User;

class SignupsChart extends DailyChart
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Signups per day';

    protected function model(): string
    {
        return User::class;
    }

    protected function label(): string
    {
        return 'Signups';
    }
}
