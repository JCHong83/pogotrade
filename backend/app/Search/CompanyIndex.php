<?php

namespace App\Search;

/**
 * Meilisearch settings for the company directory index. One document per
 * published company holds its texts in every language (tagline_ko,
 * description_de, …), so a search in any language finds it.
 */
final class CompanyIndex
{
    /** Meilisearch language codes (ISO 639-3) for the platform languages, for tokenizing. */
    private const LANGUAGES = [
        'en' => 'eng', 'ko' => 'kor', 'ja' => 'jpn', 'th' => 'tha', 'fil' => 'tgl', 'it' => 'ita', 'de' => 'deu', 'fr' => 'fra',
        'es' => 'spa', 'pt' => 'por', 'nl' => 'nld', 'pl' => 'pol',
    ];

    /** @return array<string, mixed> */
    public static function settings(): array
    {
        $texts = [];
        foreach (['tagline', 'description'] as $field) {
            foreach (array_keys(self::LANGUAGES) as $locale) {
                $texts[] = "{$field}_{$locale}";
            }
        }

        return [
            // In order of importance.
            'searchableAttributes' => ['name', 'products', ...array_filter($texts, fn ($a) => str_starts_with($a, 'tagline')), 'city', ...array_filter($texts, fn ($a) => str_starts_with($a, 'description'))],
            'filterableAttributes' => ['country', 'sector', 'sectors', 'size', 'verified', 'claimed'],
            'sortableAttributes' => ['name_sort', 'rank', 'published_at'],
            // Relevance first; among equally good matches, more complete profiles first.
            'rankingRules' => ['words', 'typo', 'proximity', 'attribute', 'sort', 'exactness', 'rank:desc'],
            'localizedAttributes' => array_map(
                fn (string $locale, string $language) => ['attributePatterns' => ["*_{$locale}"], 'locales' => [$language]],
                array_keys(self::LANGUAGES),
                self::LANGUAGES,
            ),
            'pagination' => ['maxTotalHits' => 20000],
            'faceting' => ['maxValuesPerFacet' => 200],
        ];
    }
}
