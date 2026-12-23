<?php

namespace App\Filament\Pages;

use App\Models\Company;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Sectors and countries with how many companies use each. Read-only: the
 * lists live in config/taxonomy.php and their labels in lang/<locale>/taxonomy.php,
 * so changes are made in code (and reach the search filters on the next deploy).
 */
class Taxonomy extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Directory';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.taxonomy';

    /** @return array{sectors: list<array{key: string, label: string, missing: list<string>, companies: int}>, countries: list<array{key: string, companies: int}>} */
    protected function getViewData(): array
    {
        $bySector = Company::query()->selectRaw('sector, count(*) as total')->groupBy('sector')->pluck('total', 'sector');
        $byCountry = Company::query()->selectRaw('country, count(*) as total')->groupBy('country')->pluck('total', 'country');
        /** @var list<string> $locales */
        $locales = config('app.supported_locales');
        /** @var list<string> $sectors */
        $sectors = config('taxonomy.sectors');
        /** @var list<string> $countries */
        $countries = config('taxonomy.countries');

        return [
            'sectors' => collect($sectors)->map(fn (string $key) => [
                'key' => $key,
                'label' => (string) __("taxonomy.sectors.{$key}", [], 'en'),
                // Languages that still show the raw key.
                'missing' => array_values(array_filter($locales, fn (string $l) => __("taxonomy.sectors.{$key}", [], $l) === "taxonomy.sectors.{$key}")),
                'companies' => (int) ($bySector[$key] ?? 0),
            ])->all(),
            'countries' => collect($countries)->map(fn (string $key) => [
                'key' => $key,
                'companies' => (int) ($byCountry[$key] ?? 0),
            ])->all(),
        ];
    }
}
