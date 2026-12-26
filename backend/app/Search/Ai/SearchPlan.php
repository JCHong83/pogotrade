<?php

namespace App\Search\Ai;

use App\Enums\CompanySize;

/**
 * What an AI search looks for: one group per kind of company (a café owner
 * may need roasters, machine suppliers and packaging makers), each with
 * search words and optional filters. Everything is checked against the
 * taxonomy here, so a plan never carries values the directory doesn't know.
 */
final class SearchPlan
{
    public const MAX_GROUPS = 4;

    public const MAX_TERMS = 6;

    /** @param  list<array{label: string, terms: list<string>, sectors: list<string>, countries: list<string>, sizes: list<string>}>  $groups */
    private function __construct(public readonly array $groups) {}

    /**
     * Builds a plan from untrusted data (the AI's answer, or the cache),
     * keeping only valid values. Groups with neither words nor filters are
     * dropped, as they would list the whole directory.
     *
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $sectors = config('taxonomy.sectors');
        $countries = config('taxonomy.countries');
        $sizes = array_column(CompanySize::cases(), 'value');

        $strings = fn (mixed $list) => is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
        $groups = [];

        foreach (is_array($data['groups'] ?? null) ? $data['groups'] : [] as $group) {
            if (count($groups) === self::MAX_GROUPS) {
                break;
            }
            if (! is_array($group)) {
                continue;
            }
            $terms = array_map(fn (string $t) => mb_substr(trim($t), 0, 60), $strings($group['terms'] ?? []));
            $group = [
                'label' => mb_substr(is_string($group['label'] ?? null) ? $group['label'] : '', 0, 80),
                'terms' => array_slice(array_values(array_unique(array_filter($terms))), 0, self::MAX_TERMS),
                'sectors' => self::known($strings($group['sectors'] ?? []), $sectors),
                'countries' => self::known($strings($group['countries'] ?? []), $countries),
                'sizes' => self::known($strings($group['sizes'] ?? []), $sizes),
            ];
            if ($group['terms'] || $group['sectors'] || $group['countries'] || $group['sizes']) {
                $groups[] = $group;
            }
        }

        return new self($groups);
    }

    /**
     * The values the taxonomy knows, in its own spelling. Matched ignoring case:
     * some models can return an allowed value with different capitalization.
     *
     * @param  list<string>  $values
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private static function known(array $values, array $allowed): array
    {
        $byLower = array_combine(array_map('mb_strtolower', $allowed), $allowed);
        $found = array_map(fn (string $v) => $byLower[mb_strtolower(trim($v))] ?? null, $values);

        return array_values(array_unique(array_filter($found)));
    }

    /** @return array{groups: list<array{label: string, terms: list<string>, sectors: list<string>, countries: list<string>, sizes: list<string>}>} */
    public function toArray(): array
    {
        return ['groups' => $this->groups];
    }

    public function isEmpty(): bool
    {
        return $this->groups === [];
    }
}
