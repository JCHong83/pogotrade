<?php

namespace App\Http\Controllers\Companies;

use App\Http\Controllers\Controller;
use App\Http\Resources\Companies\PublicCompanyResource;
use App\Http\Resources\Companies\PublicProductResource;
use App\Models\Company;

/** Published company profiles and products, in the request language. */
class PublicCompanyController extends Controller
{
    public function show(string $slug): PublicCompanyResource
    {
        $company = Company::published()->where('slug', $slug)->with('products.images')->firstOrFail();

        return new PublicCompanyResource($company);
    }

    public function product(string $slug, string $productSlug): PublicProductResource
    {
        $company = Company::published()->where('slug', $slug)->firstOrFail();
        $product = $company->products()->where('slug', $productSlug)->with('images')->firstOrFail();
        $product->setRelation('company', $company);

        return new PublicProductResource($product);
    }
}
