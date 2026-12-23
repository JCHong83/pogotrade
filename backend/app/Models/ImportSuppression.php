<?php

namespace App\Models;

use App\Support\Domain;
use Illuminate\Database\Eloquent\Model;

/** A listing that was taken down: imports skip records that match it. */
class ImportSuppression extends Model
{
    protected $fillable = ['import_source', 'import_ref', 'website_domain', 'company_name', 'reason'];

    public static function forCompany(Company $company, string $reason): self
    {
        return self::create([
            'import_source' => $company->import_source,
            'import_ref' => $company->import_ref,
            'website_domain' => Domain::isShared($company->website_domain) ? null : $company->website_domain,
            'company_name' => $company->name,
            'reason' => $reason,
        ]);
    }

    /** Whether an import record (by source + id, or by website domain) was taken down. */
    public static function matches(string $source, string $ref, ?string $domain): bool
    {
        return self::query()
            ->where(fn ($q) => $q->where('import_source', $source)->where('import_ref', $ref))
            ->when($domain && ! Domain::isShared($domain), fn ($q) => $q->orWhere('website_domain', $domain))
            ->exists();
    }
}
