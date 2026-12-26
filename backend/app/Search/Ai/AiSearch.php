<?php

namespace App\Search\Ai;

use App\Models\Company;
use App\Models\User;
use App\Plans\Plan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Meilisearch\Endpoints\Indexes;

/**
 * AI search, a Pro feature: a description in plain words is turned into
 * searches (SearchPlanner), each run against the directory, and the results
 * merged so every kind of company asked for shows up near the top.
 *
 * A person may use it while they belong to a company whose plan has it. New
 * searches count against that company's monthly allowance; running the same
 * search again within a day reuses its plan and costs nothing.
 */
class AiSearch
{
    /** Companies listed for one search (at most 30, as many as a page view reports). */
    public const MAX_RESULTS = 30;

    /** Companies taken from each search word. */
    private const PER_TERM = 12;

    public function __construct(private SearchPlanner $planner) {}

    /** Whether an AI service is configured at all. */
    public function configured(): bool
    {
        return in_array(config('services.ai_search.driver'), ['claude', 'fake'], true);
    }

    /**
     * The company whose allowance the person's searches use: the first of
     * their active companies with AI search and searches left (or, when all
     * have used theirs, the first with AI search).
     */
    public function companyFor(User $user): ?Company
    {
        $companies = $user->companies()->whereNull('suspended_at')->orderBy('companies.id')->get()
            ->filter(fn (Company $c) => Plan::for($c)->allows('ai_search'));

        return $companies->first(fn (Company $c) => $this->remaining($c) !== 0) ?? $companies->first();
    }

    /**
     * What the frontend needs to show the toggle.
     *
     * @return array{available: bool, remaining: int|null}
     */
    public function stateFor(User $user): array
    {
        $company = $this->configured() ? $this->companyFor($user) : null;

        return ['available' => $company !== null, 'remaining' => $company ? $this->remaining($company) : null];
    }

    /** Searches left this month, or null when unlimited. */
    public function remaining(Company $company): ?int
    {
        $limit = Plan::for($company)->limit('ai_searches');
        if ($limit === null) {
            return null;
        }

        $used = (int) DB::table('ai_search_usage')
            ->where('company_id', $company->id)->where('month', now()->format('Y-m'))->value('searches');

        return max(0, $limit - $used);
    }

    /**
     * The plan for a search: from the cache when someone ran it recently,
     * otherwise from the AI (counted for the company).
     *
     * @throws AiSearchFailed
     * @throws AiSearchLimitReached
     */
    public function plan(string $query, string $locale, Company $company): SearchPlan
    {
        $key = 'ai-search:'.sha1($locale.'|'.mb_strtolower(preg_replace('/\s+/u', ' ', trim($query))));

        $cached = Cache::get($key);
        if (is_array($cached)) {
            return SearchPlan::fromArray($cached);
        }

        if ($this->remaining($company) === 0) {
            throw new AiSearchLimitReached;
        }

        $plan = $this->planner->plan($query, $locale) ?? throw new AiSearchFailed('AI search is switched off.');
        $this->record($company);
        Cache::put($key, $plan->toArray(), now()->addDay());

        return $plan;
    }

    /**
     * Runs a plan against the directory: the companies found, best first, the
     * groups taking turns so each kind of company appears near the top.
     *
     * @return Collection<int, Company>
     */
    public function run(SearchPlan $plan): Collection
    {
        $lists = array_map(fn (array $group) => $this->searchGroup($group), $plan->groups);
        $ids = array_slice(self::takeTurns($lists), 0, self::MAX_RESULTS);

        $companies = Company::published()->withCount('products')->whereKey($ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $companies->get($id))->filter()->values();
    }

    /**
     * One group: each search word with the group's filters, the words taking
     * turns too (the first is the most important). Without words, the
     * filters alone, most complete profiles first.
     *
     * @param  array{label: string, terms: list<string>, sectors: list<string>, countries: list<string>, sizes: list<string>}  $group
     * @return list<int>
     */
    private function searchGroup(array $group): array
    {
        $filter = array_values(array_filter([
            self::in('sectors', $group['sectors']),
            self::in('country', $group['countries']),
            self::in('size', $group['sizes']),
        ]));

        $search = fn (string $words) => Company::search($words, function (Indexes $index, string $query, array $options) use ($filter) {
            $options['filter'] = $filter;
            if ($query === '') {
                $options['sort'] = ['rank:desc', 'name_sort:asc'];
            }

            return $index->search($query, $options);
        })->take(self::PER_TERM)->keys()->map(fn ($id) => (int) $id)->all();

        $lists = array_map($search, $group['terms'] ?: ['']);

        return self::takeTurns($lists);
    }

    /**
     * Merges ranked lists by taking one from each in turn, skipping repeats.
     *
     * @param  list<list<int>>  $lists
     * @return list<int>
     */
    private static function takeTurns(array $lists): array
    {
        $merged = [];
        $longest = max([0, ...array_map('count', $lists)]);

        for ($i = 0; $i < $longest; $i++) {
            foreach ($lists as $list) {
                if (isset($list[$i])) {
                    $merged[$list[$i]] = true;
                }
            }
        }

        return array_keys($merged);
    }

    /**
     * A Meilisearch filter. Values come from a SearchPlan, which only keeps
     * taxonomy values, so they are safe to quote as they are.
     *
     * @param  list<string>  $values
     */
    private static function in(string $attribute, array $values): ?string
    {
        return $values ? "{$attribute} IN [".implode(', ', array_map(fn ($v) => '"'.$v.'"', $values)).']' : null;
    }

    private function record(Company $company): void
    {
        DB::table('ai_search_usage')->upsert(
            ['company_id' => $company->id, 'month' => now()->format('Y-m'), 'searches' => 1],
            ['company_id', 'month'],
            ['searches' => DB::raw('ai_search_usage.searches + 1')],
        );
    }
}
