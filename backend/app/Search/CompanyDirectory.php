<?php

namespace App\Search;

use App\Models\Company;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Meilisearch\Endpoints\Indexes;

/**
 * Searching the public directory: full text in any language, filters, sorting
 * and per-filter counts.
 *
 * Filters are combined with AND across groups and OR within a group (two
 * countries = either country). The count next to each option ignores its own
 * group's selection, so choosing Germany still shows how many are in France.
 */
class CompanyDirectory
{
    public const PER_PAGE = 24;

    public const SORTS = ['relevance', 'name', 'newest'];

    /** Filter groups: request key => index attribute. */
    private const GROUPS = ['country' => 'country', 'sector' => 'sectors', 'size' => 'size'];

    /** @var array<string, array<string, int>>|null */
    private ?array $facets = null;

    /**
     * @param  array{q?: string|null, country?: list<string>, sector?: list<string>, size?: list<string>, verified?: bool, sort?: string|null, page?: int}  $params
     * @return LengthAwarePaginator<int, Company>
     */
    public function search(array $params): LengthAwarePaginator
    {
        $q = trim((string) ($params['q'] ?? ''));
        $filters = $this->filters($params);
        $sort = $this->sort($params['sort'] ?? null, $q !== '');
        $this->facets = null;

        return Company::search($q, function (Indexes $index, string $query, array $options) use ($filters, $sort) {
            $options['filter'] = array_values($filters);
            if ($sort) {
                $options['sort'] = $sort;
            }
            $result = $index->search($query, $options);
            $this->facets = $this->countFacets($index, $query, $filters);

            return $result;
        })
            ->query(fn ($query) => $query->withCount('products'))
            ->paginate(self::PER_PAGE, 'page', $params['page'] ?? 1);
    }

    /**
     * Counts per filter option (request key => value => count), or null when the
     * search engine doesn't provide them.
     *
     * @return array<string, array<string, int>>|null
     */
    public function facets(): ?array
    {
        return $this->facets;
    }

    /**
     * Meilisearch filter expressions per group. Values are checked against the
     * taxonomy by the request, so they are safe to quote as they are.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, string>
     */
    private function filters(array $params): array
    {
        $filters = [];

        foreach (self::GROUPS as $key => $attribute) {
            $values = $params[$key] ?? [];
            if ($values) {
                $quoted = implode(', ', array_map(fn ($v) => '"'.$v.'"', $values));
                $filters[$key] = "{$attribute} IN [{$quoted}]";
            }
        }

        if (! empty($params['verified'])) {
            $filters['verified'] = 'verified = true';
        }

        return $filters;
    }

    /** @return list<string>|null */
    private function sort(?string $sort, bool $hasQuery): ?array
    {
        return match ($sort) {
            'name' => ['name_sort:asc'],
            'newest' => ['published_at:desc'],
            // Relevance needs words to match; without them, show the most complete profiles first.
            default => $hasQuery ? null : ['rank:desc', 'name_sort:asc'],
        };
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, array<string, int>>
     */
    private function countFacets(Indexes $index, string $query, array $filters): array
    {
        $facets = [];

        foreach (self::GROUPS as $key => $attribute) {
            $others = array_values(array_diff_key($filters, [$key => true]));
            $distribution = $index->search($query, ['filter' => $others, 'facets' => [$attribute], 'limit' => 0])
                ->getFacetDistribution();
            $facets[$key] = $distribution[$attribute] ?? [];
        }

        return $facets;
    }
}
