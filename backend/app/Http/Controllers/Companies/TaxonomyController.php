<?php

namespace App\Http\Controllers\Companies;

use App\Enums\CompanySize;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class TaxonomyController extends Controller
{
    /** Options for forms and filters, with labels in the request language. */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'sectors' => array_map(
                fn (string $key) => ['key' => $key, 'label' => __("taxonomy.sectors.{$key}")],
                config('taxonomy.sectors'),
            ),
            'countries' => config('taxonomy.countries'),
            'regions' => config('taxonomy.regions'),
            'sizes' => array_column(CompanySize::cases(), 'value'),
            'locales' => config('app.supported_locales'),
        ]);
    }
}
