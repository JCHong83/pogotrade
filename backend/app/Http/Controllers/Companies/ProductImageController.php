<?php

namespace App\Http\Controllers\Companies;

use App\Http\Controllers\Controller;
use App\Http\Resources\Companies\EditableProductResource;
use App\Media\ImageStore;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ProductImageController extends Controller
{
    public const MAX_IMAGES = 8;

    public function store(Request $request, Product $product, ImageStore $images): EditableProductResource
    {
        Gate::authorize('update', $product->company);
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.max_upload_kb')]]);

        if ($product->images()->count() >= self::MAX_IMAGES) {
            throw ValidationException::withMessages(['image' => __('api.too_many_images', ['max' => self::MAX_IMAGES])]);
        }

        $product->images()->create([
            'path' => $images->store($request->file('image'), "companies/{$product->company_id}/products/{$product->id}", 'product'),
            'position' => (int) $product->images()->max('position') + 1,
        ]);

        return new EditableProductResource($product->load('images'));
    }

    public function destroy(ProductImage $image, ImageStore $images): EditableProductResource
    {
        $product = $image->product;
        Gate::authorize('update', $product->company);

        $images->delete($image->path, 'product');
        $image->delete();

        return new EditableProductResource($product->load('images'));
    }
}
