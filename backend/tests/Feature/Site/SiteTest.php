<?php

use App\Http\Controllers\Site\HomeController;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;

it('features complete profiles from both regions, without suspended ones', function () {
    $korean = Company::factory()->published()->ownedBy(User::factory()->create())
        ->count(4)->create(['country' => 'KR', 'claimed_at' => now()]);
    $european = Company::factory()->published()->count(4)->create(['country' => 'DE']);
    $verified = Company::factory()->published()->create(['country' => 'FR', 'verified_at' => now()]);
    Company::factory()->published()->create(['country' => 'IT', 'suspended_at' => now()]);
    Company::factory()->create(['country' => 'ES']); // draft

    $response = $this->getJson('/api/v1/home')->assertOk();

    $featured = collect($response->json('featured'));
    expect($featured)->toHaveCount(HomeController::FEATURED)
        // Alternating Asia and Europe, the verified company first among the European ones.
        ->and($featured->pluck('country')->all())->toBe(['KR', 'FR', 'KR', 'DE', 'KR', 'DE'])
        ->and($featured[1]['slug'])->toBe($verified->slug)
        ->and($korean->pluck('slug'))->toContain($featured[0]['slug']);
    $response->assertJsonPath('stats', ['companies' => 9, 'countries' => 3, 'asia' => 4, 'europe' => 5]);
});

it('counts the newer Asian markets as Asia, and offers them in forms and filters', function () {
    foreach (['JP', 'SG', 'HK', 'PH', 'TH'] as $country) {
        Company::factory()->published()->create(['country' => $country]);
    }
    Company::factory()->published()->create(['country' => 'DE']);

    $this->getJson('/api/v1/home')->assertJsonPath('stats', ['companies' => 6, 'countries' => 6, 'asia' => 5, 'europe' => 1]);
    $this->getJson('/api/v1/taxonomy')
        ->assertJsonPath('regions.asia', ['KR', 'JP', 'SG', 'HK', 'PH', 'TH'])
        ->assertJsonFragment(['countries' => [...config('taxonomy.regions.asia'), ...config('taxonomy.regions.europe')]]);
    // The directory filter accepts them (searching itself is covered in DirectoryTest).
    $this->getJson('/api/v1/companies?country[]=JP&country[]=TH')->assertOk();
    $this->getJson('/api/v1/companies?country[]=CN')->assertJsonValidationErrors('country.0');
});

it('lists the directory views and public pages for the sitemaps', function () {
    $company = Company::factory()->published()->create(['country' => 'DE', 'sector' => 'electronics']);
    Company::factory()->published()->create(['country' => 'KR', 'sector' => 'electronics']);
    Company::factory()->create(['country' => 'PL', 'sector' => 'logistics']); // draft
    $product = Product::factory()->for($company)->create();

    $index = $this->getJson('/api/v1/sitemap')->assertOk();
    $views = collect($index->json('views'))->map(fn ($v) => ($v['country'] ?? '-').'/'.($v['sector'] ?? '-'))->sort()->values()->all();
    expect($views)->toBe(['-/electronics', 'DE/-', 'DE/electronics', 'KR/-', 'KR/electronics'])
        ->and($index->json('pages'))->toBe(1);

    $page = $this->getJson('/api/v1/sitemap/companies?page=1')->assertOk();
    expect($page->json('data'))->toHaveCount(2)
        ->and($page->json('data.0.slug'))->toBe($company->slug)
        ->and($page->json('data.0.products.0.slug'))->toBe($product->slug);
});
