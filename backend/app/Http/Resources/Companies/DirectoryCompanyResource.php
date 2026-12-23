<?php

namespace App\Http\Resources\Companies;

use App\Media\ImageStore;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\App;

/**
 * A company as a directory search result: just what a result card shows.
 *
 * @mixin Company
 */
class DirectoryCompanyResource extends JsonResource
{
    use Localizes;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'tagline' => $this->localized('tagline', App::getLocale()),
            'country' => $this->country,
            'city' => $this->city,
            'sector' => $this->sector($this->sector),
            'size' => $this->size,
            'logo' => app(ImageStore::class)->urls($this->logo_path, 'logo'),
            'verified' => $this->verified_at !== null,
            'claimed' => $this->claimed_at !== null,
            'products_count' => (int) ($this->products_count ?? 0),
        ];
    }
}
