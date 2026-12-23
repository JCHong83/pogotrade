<?php

namespace App\Http\Controllers\Companies;

use App\Analytics\CompanyStats;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Counting visitors for company dashboards. The public pages are cached, so
 * the browser reports what it showed once the page has loaded.
 */
class StatsController extends Controller
{
    /** A company profile was viewed. Its own team doesn't count. */
    public function view(Request $request, CompanyStats $stats): Response
    {
        $data = $request->validate(['slug' => ['required', 'string', 'max:255']]);
        $company = Company::published()->where('slug', $data['slug'])->first();

        /** @var ?User $user */
        $user = $request->user('sanctum');
        if ($company && ! CompanyStats::isBot($request) && ! ($user && $company->roleOf($user))) {
            $stats->record(CompanyStats::VIEWS, [$company->id], $request);
        }

        return response()->noContent();
    }

    /** Companies shown on a page of directory results. */
    public function appearances(Request $request, CompanyStats $stats): Response
    {
        $data = $request->validate([
            'slugs' => ['required', 'array', 'max:30'],
            'slugs.*' => ['string', 'max:255'],
        ]);

        if (! CompanyStats::isBot($request)) {
            $ids = Company::published()->whereIn('slug', $data['slugs'])->pluck('id')->all();
            $stats->record(CompanyStats::APPEARANCES, $ids, $request);
        }

        return response()->noContent();
    }
}
