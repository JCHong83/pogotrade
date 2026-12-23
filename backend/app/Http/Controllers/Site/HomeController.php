<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Resources\Companies\DirectoryCompanyResource;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** What the landing page shows: a few strong profiles from both regions and the directory's size. */
class HomeController extends Controller
{
    public const FEATURED = 6;

    public function __invoke(): JsonResponse
    {
        // Ids and counts are cached; the cards are rendered fresh in the request's language.
        $data = Cache::remember('home', now()->addMinutes(10), fn () => [
            'featured' => $this->featuredIds(),
            'stats' => $this->stats(),
        ]);

        $companies = Company::published()->withCount('products')->whereIn('id', $data['featured'])->get()
            ->sortBy(fn (Company $c) => array_search($c->id, $data['featured'], true))->values();

        return response()->json([
            'featured' => DirectoryCompanyResource::collection($companies),
            'stats' => $data['stats'],
        ]);
    }

    /**
     * Verified, then the most complete profiles (claimed ones with a logo and
     * description rank highest), alternating Korea and Europe.
     *
     * @return list<int>
     */
    private function featuredIds(): array
    {
        $rank = fn (Collection $companies) => $companies
            ->sortByDesc(fn (Company $c) => [$c->verified_at !== null ? 1 : 0, $c->completeness()])
            ->values();

        $candidates = Company::published()->with('products:id,company_id')
            ->orderByRaw('claimed_at is null')->latest('updated_at')->limit(300)->get();
        [$korea, $europe] = $candidates->partition(fn (Company $c) => $c->country === 'KR');
        $korea = $rank($korea);
        $europe = $rank($europe);

        $ids = [];
        for ($i = 0; count($ids) < self::FEATURED && ($i < $korea->count() || $i < $europe->count()); $i++) {
            foreach ([$korea, $europe] as $list) {
                if (isset($list[$i]) && count($ids) < self::FEATURED) {
                    $ids[] = $list[$i]->id;
                }
            }
        }

        return $ids;
    }

    /** @return array{companies: int, countries: int, korea: int, europe: int} */
    private function stats(): array
    {
        $byCountry = Company::published()->toBase()->selectRaw('country, count(*) as total')->groupBy('country')->pluck('total', 'country');
        $korea = (int) ($byCountry['KR'] ?? 0);
        $total = (int) $byCountry->sum();

        return [
            'companies' => $total,
            'countries' => $byCountry->count(),
            'korea' => $korea,
            'europe' => $total - $korea,
        ];
    }
}
