<?php

namespace App\Http\Resources\Messaging;

use App\Media\ImageStore;
use App\Models\Company;

/** The other company in a thread, as shown next to it. */
final class CompanyBadge
{
    /** @return array<string, mixed> */
    public static function from(Company $company): array
    {
        return [
            'id' => $company->id,
            'slug' => $company->slug,
            'name' => $company->name,
            'country' => $company->country,
            'logo' => app(ImageStore::class)->urls($company->logo_path, 'logo'),
            'published' => $company->isPublished(),
        ];
    }
}
