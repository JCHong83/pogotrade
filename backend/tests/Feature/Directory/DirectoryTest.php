<?php

use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\Product;
use Meilisearch\Client;
use Meilisearch\Contracts\TasksQuery;

/** These tests use the real Meilisearch (a "testing_" index), like production. */
function waitForSearchIndex(): void
{
    $client = app(Client::class);
    for ($i = 0; $i < 100; $i++) {
        $busy = $client->getTasks((new TasksQuery)->setStatuses(['enqueued', 'processing']))->getResults();
        if ($busy === []) {
            return;
        }
        usleep(50_000);
    }
    throw new RuntimeException('Meilisearch did not finish indexing.');
}

beforeEach(function () {
    config(['scout.driver' => 'meilisearch']);
    $this->artisan('scout:sync-index-settings')->assertSuccessful();
    waitForSearchIndex();

    // Claimed, complete: Korean electronics maker that also sells cosmetics.
    $this->hanbit = Company::factory()->published()->create([
        'name' => 'Hanbit Electronics', 'country' => 'KR', 'sector' => 'electronics', 'size' => '51-250',
        'source_locale' => 'ko', 'city' => 'Seoul', 'claimed_at' => now(), 'verified_at' => now(),
        'description' => ['ko' => '반도체 패키징 부품을 생산합니다.', 'en' => 'We make semiconductor packaging parts.'],
        'tagline' => ['ko' => '정밀 부품'],
    ]);
    $product = new Product(['sector' => 'cosmetics_beauty']);
    $product->company()->associate($this->hanbit);
    $product->setTranslation('name', 'ko', '수분 크림')->setTranslation('name', 'en', 'Hydrating cream');
    $product->slug = 'cream';
    $product->save();

    // Imported, unclaimed.
    $this->mueller = Company::factory()->published()->create([
        'name' => 'Müller Maschinenbau', 'country' => 'DE', 'sector' => 'industrial_machinery', 'size' => '251-1000',
        'source_locale' => 'de', 'description' => ['de' => 'Sondermaschinen für die Automobilindustrie.'],
    ]);
    $this->lombarda = Company::factory()->published()->create([
        'name' => 'Tessitura Lombarda', 'country' => 'IT', 'sector' => 'fashion_textiles', 'size' => '11-50',
        'source_locale' => 'it', 'description' => ['it' => 'Tessuti in seta dal 1971.'],
    ]);
    $this->draft = Company::factory()->create(['name' => 'Hidden Draft Co', 'country' => 'DE', 'sector' => 'electronics']);

    waitForSearchIndex();
});

afterEach(function () {
    app(Client::class)->deleteIndex('testing_companies');
});

it('lists published companies only, most complete first', function () {
    $this->getJson('/api/v1/companies')
        ->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('data.0.slug', $this->hanbit->slug)
        ->assertJsonPath('data.0.products_count', 1)
        ->assertJsonPath('data.0.claimed', true)
        ->assertJsonMissing(['slug' => $this->draft->slug]);
});

it('finds companies in any language, by name, description and product', function (string $q, string $company) {
    $this->getJson('/api/v1/companies?q='.urlencode($q))
        ->assertOk()
        ->assertJsonPath('data.0.slug', $this->{$company}->slug);
})->with([
    'Korean description' => ['반도체', 'hanbit'],
    'English translation' => ['semiconductor', 'hanbit'],
    'product name' => ['hydrating cream', 'hanbit'],
    'German, typo' => ['Sondermaschnen', 'mueller'],
    'name without accents' => ['muller', 'mueller'],
    'Italian' => ['seta', 'lombarda'],
]);

it('shows the tagline in the requested language, falling back to the original', function () {
    $this->getJson('/api/v1/companies?q=hanbit', ['Accept-Language' => 'fr'])
        ->assertJsonPath('data.0.tagline', '정밀 부품');
});

it('filters by country, sector (including product categories), size and verification', function () {
    $slugs = fn (string $query) => collect($this->getJson("/api/v1/companies?{$query}")->assertOk()->json('data'))->pluck('slug')->all();

    expect($slugs('country[]=DE&country[]=IT'))->toEqualCanonicalizing([$this->mueller->slug, $this->lombarda->slug])
        ->and($slugs('sector[]=cosmetics_beauty'))->toBe([$this->hanbit->slug])
        ->and($slugs('size[]=11-50'))->toBe([$this->lombarda->slug])
        ->and($slugs('verified=1'))->toBe([$this->hanbit->slug])
        ->and($slugs('country[]=KR&sector[]=fashion_textiles'))->toBe([]);
});

it('counts each filter option without its own group selection', function () {
    $this->getJson('/api/v1/companies?country[]=DE')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('facets.country.KR', 1)
        ->assertJsonPath('facets.country.IT', 1)
        ->assertJsonPath('facets.sector.industrial_machinery', 1)
        ->assertJsonMissingPath('facets.sector.electronics');
});

it('sorts by name and by newest', function () {
    $this->lombarda->forceFill(['published_at' => now()->addDay()])->save();
    waitForSearchIndex();

    expect($this->getJson('/api/v1/companies?sort=name')->json('data.*.slug'))
        ->toBe([$this->hanbit->slug, $this->mueller->slug, $this->lombarda->slug])
        ->and($this->getJson('/api/v1/companies?sort=newest')->json('data.0.slug'))->toBe($this->lombarda->slug);
});

it('keeps the index in sync with publishing and product changes', function () {
    $this->mueller->forceFill(['status' => CompanyStatus::Draft])->save();
    $product = new Product(['sector' => 'automotive']);
    $product->company()->associate($this->lombarda);
    $product->setTranslation('name', 'it', 'Seta tecnica per interni auto');
    $product->slug = 'auto';
    $product->save();
    waitForSearchIndex();

    $this->getJson('/api/v1/companies?q=Sondermaschinen')->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/companies?sector[]=automotive')->assertJsonPath('data.0.slug', $this->lombarda->slug);
});

it('rejects unknown filter values', function () {
    $this->getJson('/api/v1/companies?country[]=US&sort=random')->assertJsonValidationErrors(['country.0', 'sort']);
});
