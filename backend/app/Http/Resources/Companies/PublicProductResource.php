<?php

namespace App\Http\Resources\Companies;

use App\Media\ImageStore;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class PublicProductResource extends JsonResource
{
    use Localizes;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $images = app(ImageStore::class);

        return [
            'slug' => $this->slug,
            ...$this->localizedFields($this->resource, ['name', 'description']),
            'sector' => $this->sector($this->sector),
            'images' => $this->images->map(fn ($image) => $images->urls($image->path, 'product'))->values(),
            'company' => $this->whenLoaded('company', fn () => [
                'slug' => $this->company->slug,
                'name' => $this->company->name,
            ]),
        ];
    }
}
