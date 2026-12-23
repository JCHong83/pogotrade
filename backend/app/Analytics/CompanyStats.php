<?php

namespace App\Analytics;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Profile views and search appearances for the company dashboard.
 *
 * Each visitor counts once per company and day. A visitor is a hash of their
 * IP address and browser, salted per day and kept only in the cache until the
 * day ends: nothing about visitors is stored, and no cookie is set.
 */
class CompanyStats
{
    public const VIEWS = 'profile_views';

    public const APPEARANCES = 'search_appearances';

    /** Crawlers and link previews aren't visitors. */
    private const BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse|curl|wget|python|okhttp|java\//i';

    public static function isBot(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        return $agent === '' || preg_match(self::BOTS, $agent) === 1;
    }

    /**
     * Count one visitor for each of the given companies (once per day each).
     *
     * @param  list<int>  $companyIds
     */
    public function record(string $metric, array $companyIds, Request $request): void
    {
        $today = now()->toDateString();
        $visitor = hash('sha256', $today.'|'.config('app.key').'|'.$request->ip().'|'.$request->userAgent());
        $until = now()->endOfDay();

        $new = array_values(array_filter(
            array_unique($companyIds),
            fn (int $id) => Cache::add("stats:{$metric}:{$id}:{$visitor}", true, $until),
        ));

        if ($new) {
            $this->increment($metric, $new, $today);
        }
    }

    /** @param  list<int>  $companyIds */
    private function increment(string $metric, array $companyIds, string $date): void
    {
        $rows = array_map(fn (int $id) => ['company_id' => $id, 'date' => $date, $metric => 1], $companyIds);

        // One statement for all companies; concurrent requests add up instead of overwriting.
        DB::table('company_daily_stats')->upsert($rows, ['company_id', 'date'], [
            $metric => DB::raw("company_daily_stats.{$metric} + 1"),
        ]);
    }

    /**
     * Daily counts for a company over the last $days days (today included), with
     * the totals of that period and of the period before it.
     *
     * @return array{days: list<array{date: string, profile_views: int, search_appearances: int}>, totals: array<string, int>, previous: array<string, int>}
     */
    public function summary(Company $company, int $days = 30): array
    {
        $start = now()->startOfDay()->subDays($days - 1);
        $previousStart = $start->copy()->subDays($days);

        $rows = DB::table('company_daily_stats')
            ->where('company_id', $company->id)
            ->where('date', '>=', $previousStart->toDateString())
            ->get(['date', self::VIEWS, self::APPEARANCES])
            ->keyBy(fn ($row) => Carbon::parse($row->date)->toDateString());

        $series = [];
        $totals = [self::VIEWS => 0, self::APPEARANCES => 0];
        $previous = $totals;

        for ($i = 0; $i < $days * 2; $i++) {
            $date = $previousStart->copy()->addDays($i)->toDateString();
            $row = $rows->get($date);
            $counts = [self::VIEWS => (int) ($row->{self::VIEWS} ?? 0), self::APPEARANCES => (int) ($row->{self::APPEARANCES} ?? 0)];

            if ($i < $days) {
                $previous[self::VIEWS] += $counts[self::VIEWS];
                $previous[self::APPEARANCES] += $counts[self::APPEARANCES];
            } else {
                $totals[self::VIEWS] += $counts[self::VIEWS];
                $totals[self::APPEARANCES] += $counts[self::APPEARANCES];
                $series[] = ['date' => $date, ...$counts];
            }
        }

        return ['days' => $series, 'totals' => $totals, 'previous' => $previous];
    }
}
