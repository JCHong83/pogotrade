<?php

namespace App\Http\Resources\Companies;

use App\Media\ImageStore;
use App\Models\Company;
use App\Plans\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Everything a company member needs to edit the profile, in all languages.
 *
 * @mixin Company
 */
class EditableCompanyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'source_locale' => $this->source_locale,
            'translations' => [
                'tagline' => (object) $this->getTranslations('tagline'),
                'description' => (object) $this->getTranslations('description'),
            ],
            'translation_status' => (object) ($this->translation_status ?? []),
            'country' => $this->country,
            'sector' => $this->sector,
            'size' => $this->size,
            'founded_year' => $this->founded_year,
            'website' => $this->website,
            'email' => $this->email,
            'phone' => $this->phone,
            'city' => $this->city,
            'address' => $this->address,
            'contacts' => $this->contacts ?? [],
            'show_contact' => $this->show_contact,
            'logo' => app(ImageStore::class)->urls($this->logo_path, 'logo'),
            'status' => $this->status,
            'published_at' => $this->published_at,
            'verified' => $this->verified_at !== null,
            'suspended' => $this->isSuspended(),
            'role' => $request->user() ? $this->roleOf($request->user()) : null,
            // What the plan allows, e.g. automatic translation.
            'plan' => ($plan = Plan::for($this->resource))->key,
            'features' => $plan->features(),
            'products' => EditableProductResource::collection($this->whenLoaded('products')),
        ];
    }
}
