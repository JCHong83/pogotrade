<?php

namespace App\Models;

use App\Enums\CompanyOrigin;
use App\Enums\CompanyRole;
use App\Enums\CompanySize;
use App\Enums\CompanyStatus;
use App\Models\Concerns\HasMachineTranslations;
use App\Support\Domain;
use App\Support\Slug;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property CompanyStatus $status
 * @property CompanyOrigin $origin
 * @property ?CompanySize $size
 * @property array<string, array<string, string>>|null $translation_status
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, HasMachineTranslations;

    /** Slugs that would collide with app routes. */
    public const RESERVED_SLUGS = ['new', 'edit', 'search', 'manage'];

    /** @var list<string> */
    public array $translatable = ['tagline', 'description'];

    protected $fillable = [
        'name', 'source_locale', 'country', 'sector', 'size', 'founded_year',
        'website', 'email', 'phone', 'city', 'address', 'registration_number',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft', 'origin' => 'registered'];

    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
            'origin' => CompanyOrigin::class,
            'imported_at' => 'datetime',
            'claimed_at' => 'datetime',
            'size' => CompanySize::class,
            'translation_status' => 'array',
            'published_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Company $company) {
            $company->slug ??= static::uniqueSlug($company->name);
        });

        static::saving(function (Company $company) {
            if ($company->isDirty('website')) {
                $company->website_domain = Domain::fromUrl($company->website);
            }
        });
    }

    public static function uniqueSlug(string $name): string
    {
        $base = Slug::make($name, 'company');
        if (in_array($base, self::RESERVED_SLUGS, true)) {
            $base .= '-company';
        }

        $slug = $base;
        while (static::where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }

    public function sourceLocale(): string
    {
        return $this->source_locale;
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<CompanyClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(CompanyClaim::class);
    }

    public function isClaimed(): bool
    {
        return $this->claimed_at !== null;
    }

    /**
     * Domains that prove someone works here when their verified email is on
     * them: the website's, and the listed email address's.
     *
     * @return list<string>
     */
    public function ownDomains(): array
    {
        $domains = [$this->website_domain, Domain::fromEmail($this->email)];

        return array_values(array_unique(array_filter($domains, fn ($d) => $d && ! Domain::isShared($d))));
    }

    public function roleOf(User $user): ?CompanyRole
    {
        $role = $this->members()->whereKey($user->getKey())->first()?->getRelationValue('pivot')?->getAttribute('role');

        return $role ? CompanyRole::from($role) : null;
    }

    public function isPublished(): bool
    {
        return $this->status === CompanyStatus::Published;
    }

    /**
     * @param  Builder<Company>  $query
     * @return Builder<Company>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', CompanyStatus::Published);
    }
}
