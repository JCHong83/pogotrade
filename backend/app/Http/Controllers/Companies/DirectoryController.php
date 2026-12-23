<?php

namespace App\Http\Controllers\Companies;

use App\Enums\CompanySize;
use App\Http\Controllers\Controller;
use App\Http\Resources\Companies\DirectoryCompanyResource;
use App\Search\CompanyDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The public company directory: free, no account needed. */
class DirectoryController extends Controller
{
    public function __invoke(Request $request, CompanyDirectory $directory): JsonResponse
    {
        $params = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'country' => ['array', 'max:40'],
            'country.*' => [Rule::in(config('taxonomy.countries'))],
            'sector' => ['array', 'max:20'],
            'sector.*' => [Rule::in(config('taxonomy.sectors'))],
            'size' => ['array'],
            'size.*' => [Rule::enum(CompanySize::class)],
            'verified' => ['boolean'],
            'sort' => ['nullable', Rule::in(CompanyDirectory::SORTS)],
            'page' => ['integer', 'min:1', 'max:'.intdiv(20000, CompanyDirectory::PER_PAGE)],
        ]);

        $results = $directory->search([
            'q' => $params['q'] ?? null,
            'country' => array_values(array_unique($params['country'] ?? [])),
            'sector' => array_values(array_unique($params['sector'] ?? [])),
            'size' => array_values(array_unique($params['size'] ?? [])),
            'verified' => (bool) ($params['verified'] ?? false),
            'sort' => $params['sort'] ?? null,
            'page' => (int) ($params['page'] ?? 1),
        ]);

        return response()->json([
            'data' => DirectoryCompanyResource::collection($results->items())->resolve($request),
            'meta' => [
                'total' => $results->total(),
                'page' => $results->currentPage(),
                'per_page' => $results->perPage(),
                'last_page' => $results->lastPage(),
            ],
            'facets' => $directory->facets(),
        ]);
    }
}
