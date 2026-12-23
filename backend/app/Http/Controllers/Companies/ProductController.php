<?php

namespace App\Http\Controllers\Companies;

use App\Http\Controllers\Controller;
use App\Http\Resources\Companies\EditableProductResource;
use App\Media\ImageStore;
use App\Models\Company;
use App\Models\Product;
use App\Plans\Plan;
use App\Translation\AutoTranslate;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function store(Request $request, Company $company): EditableProductResource
    {
        Gate::authorize('update', $company);

        $max = min(Plan::for($company)->limit('products') ?? PHP_INT_MAX, (int) config('plans.max_products'));
        if ($company->products()->count() >= $max) {
            throw ValidationException::withMessages(['name' => __('api.too_many_products', ['max' => $max])]);
        }

        // A new product is written in the company's own language.
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'sector' => ['nullable', Rule::in(config('taxonomy.sectors'))],
        ]);

        $product = new Product(['sector' => $data['sector'] ?? $company->sector]);
        $product->company()->associate($company);
        $product->position = (int) $company->products()->max('position') + 1;
        $toTranslate = $product->writeTranslations($company->source_locale, [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);
        $product->assignSlug();
        $product->save();

        AutoTranslate::after($product, $toTranslate);

        return new EditableProductResource($product->refresh()->load('images'));
    }

    public function show(Product $product): EditableProductResource
    {
        Gate::authorize('manage', $product->company);

        return new EditableProductResource($product->load('images'));
    }

    public function update(Request $request, Product $product): EditableProductResource
    {
        Gate::authorize('update', $product->company);

        $data = $request->validate([
            'locale' => ['required_with:name,description', Rule::in(config('app.supported_locales'))],
            'name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'sector' => ['sometimes', 'nullable', Rule::in(config('taxonomy.sectors'))],
            'position' => ['sometimes', 'integer', 'min:0', 'max:10000'],
        ]);

        $isSource = ($data['locale'] ?? null) === $product->sourceLocale();
        if ($isSource) {
            $request->validate(['name' => ['sometimes', 'required']]); // the original name can't be removed
        }

        $product->fill(collect($data)->only(['sector', 'position'])->all());

        $toTranslate = isset($data['locale'])
            ? $product->writeTranslations($data['locale'], array_intersect_key($data, array_flip(['name', 'description'])))
            : [];

        if ($isSource && in_array('name', $toTranslate, true)) {
            $product->assignSlug();
        }

        $product->save();

        AutoTranslate::after($product, $toTranslate);

        return new EditableProductResource($product->refresh()->load('images'));
    }

    public function destroy(Product $product, ImageStore $images): Response
    {
        Gate::authorize('update', $product->company);

        foreach ($product->images as $image) {
            $images->delete($image->path, 'product');
        }
        $product->delete();

        return response()->noContent();
    }
}
