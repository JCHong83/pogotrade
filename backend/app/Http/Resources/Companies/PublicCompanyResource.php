<?php

namespace App\Http\Resources\Companies;

use App\Media\ImageStore;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Company */
class PublicCompanyResource extends JsonResource
{
    use Localizes;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            ...$this->localizedFields($this->resource, ['tagline', 'description']),
            'source_locale' => $this->source_locale,
            'country' => $this->country,
            'sector' => $this->sector($this->sector),
            'size' => $this->size,
            'founded_year' => $this->founded_year,
            'website' => $this->website,
            'city' => $this->city,
            // Contact details are fetched on demand (contact-details), not printed in the page:
            // email and phone for everyone, the address and contact people for Pro members.
            'has_contact_details' => $this->showsContactDetails() && ($this->email || $this->phone),
            'has_pro_contact_details' => $this->hasProContactDetails(),
            'logo' => app(ImageStore::class)->urls($this->logo_path, 'logo'),
            'verified' => $this->verified_at !== null,
            // Imported from public sources and not yet taken over by the company.
            'claimed' => $this->claimed_at !== null,
            // Where an imported profile's data comes from, until the company takes it over.
            'source' => $this->import_source && $this->claimed_at === null ? [
                'name' => config("imports.sources.{$this->import_source}.name") ?? $this->import_source,
                'url' => $this->source_url ?: config("imports.sources.{$this->import_source}.url"),
            ] : null,
            'products' => PublicProductResource::collection($this->whenLoaded('products')),
        ];
    }
}
