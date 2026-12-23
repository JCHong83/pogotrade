<?php

namespace App\Http\Resources\Companies;

use App\Media\ImageStore;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class EditableProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $images = app(ImageStore::class);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'translations' => [
                'name' => (object) $this->getTranslations('name'),
                'description' => (object) $this->getTranslations('description'),
            ],
            'translation_status' => (object) ($this->translation_status ?? []),
            'sector' => $this->sector,
            'position' => $this->position,
            'images' => $this->images->map(fn ($image) => [
                'id' => $image->id,
                ...$images->urls($image->path, 'product') ?? [],
            ])->values(),
        ];
    }
}
