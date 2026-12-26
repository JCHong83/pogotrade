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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Cashier\Billable;
use Laravel\Scout\Searchable;

/**
 * @property CompanyStatus $status
 * @property CompanyOrigin $origin
 * @property ?Carbon $published_at
 * @property ?CompanySize $size
 * @property array<string, array<string, string>>|null $translation_status
 * @property array<string, array<string, string>>|null $translation_sources
 * @property list<array{name: string, role: ?string, email: ?string, phone: ?string}>|null $contacts
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use Billable, HasFactory, HasMachineTranslations, Searchable;

    /** Slugs that would collide with app routes. */
    public const RESERVED_SLUGS = ['new', 'edit', 'search', 'manage'];

    /** @var list<string> */
    public array $translatable = ['tagline', 'description'];

    protected $fillable = [
        'name', 'source_locale', 'country', 'sector', 'size', 'founded_year',
        'website', 'email', 'phone', 'city', 'address', 'contacts', 'registration_number', 'show_contact',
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
            'show_contact' => 'boolean',
            'contacts' => 'array',
            'size' => CompanySize::class,
            'translation_status' => 'array',
            'translation_sources' => 'array',
            'published_at' => 'datetime',
            'verified_at' => 'datetime',
            'suspended_at' => 'datetime',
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

    /** @return HasMany<CompanyInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(CompanyInvitation::class);
    }

    /** @return HasMany<CompanyClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(CompanyClaim::class);
    }

    /** Email and phone on the public profile: as found publicly until claimed, then the company's choice. */
    public function showsContactDetails(): bool
    {
        return ! $this->isClaimed() || $this->show_contact;
    }

    /**
     * The street address, for members of Pro companies: only once the company
     * has claimed its profile and chosen to show contact details. Addresses
     * from imports (often a home address for small firms) are never shown.
     */
    public function showsAddress(): bool
    {
        return $this->isClaimed() && $this->show_contact && filled($this->address);
    }

    /**
     * People in charge the company lists, for members of Pro companies.
     *
     * @return list<array{name: string, role: ?string, email: ?string, phone: ?string}>
     */
    public function contactPeople(): array
    {
        return $this->isClaimed() ? ($this->contacts ?? []) : [];
    }

    /** Whether contact details exist that only members of Pro companies see. */
    public function hasProContactDetails(): bool
    {
        return $this->showsAddress() || $this->contactPeople() !== [];
    }

    /**
     * Members who answer contact requests and get notified: owners and admins.
     *
     * @return Collection<int, User>
     */
    public function managers(): Collection
    {
        return $this->members()->wherePivotIn('role', [CompanyRole::Owner->value, CompanyRole::Admin->value])->get();
    }

    /** The first owner: the contact for billing. */
    public function billingContact(): ?User
    {
        return $this->members()->wherePivot('role', CompanyRole::Owner->value)->orderBy('company_user.created_at')->first();
    }

    /** Stripe customer: the company, invoiced under its name. */
    public function stripeName(): ?string
    {
        return $this->name;
    }

    /** Invoices and receipts go to the owner, not to the public contact address. */
    public function stripeEmail(): ?string
    {
        return $this->billingContact()?->email;
    }

    /**
     * Invoices, receipts and the billing portal in the owner's language.
     *
     * @return list<string>
     */
    public function stripePreferredLocales(): array
    {
        return [$this->billingContact()->locale ?? $this->source_locale];
    }

    /** @return array<string, string> */
    public function stripeMetadata(): array
    {
        return ['company_id' => (string) $this->id, 'slug' => $this->slug];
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

    /**
     * How complete the profile is, 0–100: ranks the directory (claimed, filled-in
     * profiles first) and is the dashboard's completeness score.
     */
    public function completeness(): int
    {
        return array_sum(array_map(fn (array $check) => $check['done'] ? $check['points'] : 0, $this->completenessChecks()));
    }

    /**
     * The parts of the completeness score: what each is worth and whether it's done.
     *
     * @return array<string, array{points: int, done: bool}>
     */
    public function completenessChecks(): array
    {
        $source = $this->source_locale;
        $products = $this->relationLoaded('products') ? $this->products->count() : $this->products()->count();
        $checks = [
            'claimed' => [40, $this->isClaimed()],
            'description' => [15, (bool) $this->getTranslation('description', $source, false)],
            'tagline' => [5, (bool) $this->getTranslation('tagline', $source, false)],
            'logo' => [15, (bool) $this->logo_path],
            'products' => [15, $products > 0],
            'website' => [5, (bool) $this->website],
            'city' => [5, (bool) $this->city],
        ];

        return array_map(fn (array $c) => ['points' => $c[0], 'done' => $c[1]], $checks);
    }

    /** Contact requests sent in the last 24 hours (limited per plan). */
    public function contactRequestsSentToday(): int
    {
        return Conversation::where('initiator_company_id', $this->id)->where('created_at', '>=', now()->subDay())->count();
    }

    public function shouldBeSearchable(): bool
    {
        return $this->isPublished();
    }

    /** @return array<string, mixed> */
    public function toSearchableArray(): array
    {
        $this->loadMissing('products');

        $document = [
            'id' => $this->id,
            'name' => $this->name,
            'name_sort' => Str::lower(Str::ascii($this->name)) ?: Str::lower($this->name),
            'city' => $this->city,
            'country' => $this->country,
            'sector' => $this->sector,
            // Active in: its own sector and its products' categories.
            'sectors' => $this->products->pluck('sector')->push($this->sector)->filter()->unique()->values()->all(),
            'size' => $this->size?->value,
            'verified' => $this->verified_at !== null,
            'claimed' => $this->isClaimed(),
            'rank' => $this->completeness(),
            'published_at' => $this->published_at?->getTimestamp(),
            // Product names in every language they exist in.
            'products' => $this->products->flatMap(fn (Product $p) => array_values($p->getTranslations('name')))->unique()->values()->all(),
        ];

        foreach (['tagline', 'description'] as $field) {
            foreach ($this->getTranslations($field) as $locale => $text) {
                $document["{$field}_{$locale}"] = $text;
            }
        }

        return $document;
    }

    /**
     * @param  Builder<Company>  $query
     * @return Builder<Company>
     */
    protected function makeAllSearchableUsing(Builder $query): Builder
    {
        return $query->with('products');
    }

    /** Public: published by the company and not suspended by the platform team. */
    public function isPublished(): bool
    {
        return $this->status === CompanyStatus::Published && ! $this->isSuspended();
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /**
     * @param  Builder<Company>  $query
     * @return Builder<Company>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', CompanyStatus::Published)->whereNull('suspended_at');
    }
}
