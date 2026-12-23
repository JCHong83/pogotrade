<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * What the frontend's sitemaps list: the indexable directory views (one
 * country and/or one sector with companies in it) and the public company and
 * product pages, in pages of PER_PAGE companies.
 */
class SitemapController extends Controller
{
    public const PER_PAGE = 1000;

    public function index(): JsonResponse
    {
        $views = Company::published()->toBase()
            ->selectRaw('country, sector, count(*) as total, max(updated_at) as updated_at')
            ->groupBy('country', 'sector')->get();

        $entries = [];
        $add = function (?string $country, ?string $sector, string $updatedAt) use (&$entries) {
            $key = "{$country}|{$sector}";
            if (! isset($entries[$key]) || $entries[$key]['updated_at'] < $updatedAt) {
                $entries[$key] = ['country' => $country, 'sector' => $sector, 'updated_at' => $updatedAt];
            }
        };
        foreach ($views as $view) {
            $add($view->country, null, $view->updated_at);
            $add(null, $view->sector, $view->updated_at);
            $add($view->country, $view->sector, $view->updated_at);
        }

        $companies = Company::published()->count();

        return response()->json([
            'views' => array_values(array_map(fn (array $e) => [...$e, 'updated_at' => $this->iso($e['updated_at'])], $entries)),
            'updated_at' => $this->iso($views->max('updated_at')),
            'pages' => max(1, (int) ceil($companies / self::PER_PAGE)),
        ]);
    }

    public function companies(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query('page', '1'));
        $companies = Company::published()->orderBy('id')
            ->forPage($page, self::PER_PAGE)
            ->get(['id', 'slug', 'updated_at']);

        $products = Product::whereIn('company_id', $companies->pluck('id'))
            ->orderBy('position')->get(['company_id', 'slug', 'updated_at'])->groupBy('company_id');

        return response()->json([
            'data' => $companies->map(fn (Company $c) => [
                'slug' => $c->slug,
                'updated_at' => $c->updated_at?->toIso8601String(),
                'products' => ($products[$c->id] ?? collect())->map(fn (Product $p) => [
                    'slug' => $p->slug,
                    'updated_at' => $p->updated_at?->toIso8601String(),
                ])->values(),
            ]),
        ]);
    }

    private function iso(?string $timestamp): ?string
    {
        return $timestamp ? Carbon::parse($timestamp)->toIso8601String() : null;
    }
}
