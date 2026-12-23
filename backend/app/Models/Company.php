<?php

namespace App\Models;

use App\Enums\CompanyRole;
use App\Enums\CompanySize;
use App\Enums\CompanyStatus;
use App\Models\Concerns\HasMachineTranslations;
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
        'website', 'email', 'phone', 'city', 'address',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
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
