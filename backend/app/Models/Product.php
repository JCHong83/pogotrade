<?php

namespace App\Models;

use App\Models\Concerns\HasMachineTranslations;
use App\Support\Slug;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property array<string, array<string, string>>|null $translation_status
 * @property array<string, array<string, string>>|null $translation_sources
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasMachineTranslations;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $fillable = ['sector', 'position'];

    /**
     * The company's search document includes its products: re-index it on changes.
     *
     * @var list<string>
     */
    protected $touches = ['company'];

    protected function casts(): array
    {
        return ['translation_status' => 'array', 'translation_sources' => 'array'];
    }

    public function sourceLocale(): string
    {
        return $this->company->source_locale;
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position')->orderBy('id');
    }

    /** Slug from the source-language name, unique within the company. */
    public function assignSlug(): void
    {
        $base = Slug::make((string) $this->getTranslation('name', $this->sourceLocale(), false), 'product');
        $slug = $base;

        while (static::where('company_id', $this->company_id)->where('slug', $slug)->whereKeyNot($this->getKey())->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        $this->slug = $slug;
    }
}
