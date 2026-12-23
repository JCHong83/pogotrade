<?php

use App\Models\Company;
use App\Models\Product;

it('hides draft companies', function () {
    $company = Company::factory()->create();

    $this->getJson("/api/v1/companies/{$company->slug}")->assertNotFound();
});

it('shows a published company in the requested language, flagging machine translations', function () {
    $company = Company::factory()->published()->create(['sector' => 'electronics']);
    $company->writeTranslations('en', ['tagline' => 'Smart sensors']);
    $company->putMachineTranslation('ko', 'tagline', '스마트 센서', 'Smart sensors');
    $company->save();

    $this->getJson("/api/v1/companies/{$company->slug}", ['Accept-Language' => 'ko'])
        ->assertOk()
        ->assertJsonPath('data.tagline', '스마트 센서')
        ->assertJsonPath('data.machine_translated.tagline', true)
        ->assertJsonPath('data.sector.label', __('taxonomy.sectors.electronics', [], 'ko'))
        ->assertJsonMissingPath('data.email');
});

it('falls back to the source language when there is no translation', function () {
    $company = Company::factory()->published()->create();

    $this->getJson("/api/v1/companies/{$company->slug}", ['Accept-Language' => 'pl'])
        ->assertJsonPath('data.description', $company->getTranslation('description', 'en'))
        ->assertJsonPath('data.machine_translated.description', false);
});

it('lists products and shows a product page', function () {
    $company = Company::factory()->published()->create();
    $product = Product::factory()->for($company)->create();

    $this->getJson("/api/v1/companies/{$company->slug}")->assertJsonCount(1, 'data.products');
    $this->getJson("/api/v1/companies/{$company->slug}/products/{$product->slug}")
        ->assertOk()
        ->assertJsonPath('data.name', $product->getTranslation('name', 'en'))
        ->assertJsonPath('data.company.slug', $company->slug);
    $this->getJson("/api/v1/companies/{$company->slug}/products/missing")->assertNotFound();
});

it('serves localized taxonomy options', function () {
    $this->getJson('/api/v1/taxonomy', ['Accept-Language' => 'de'])
        ->assertOk()
        ->assertJsonPath('sectors.0.label', __('taxonomy.sectors.agriculture_food', [], 'de'))
        ->assertJsonCount(count(config('taxonomy.countries')), 'countries');
});

it('has sector labels in every language', function () {
    foreach (config('app.supported_locales') as $locale) {
        foreach (config('taxonomy.sectors') as $sector) {
            expect(trans("taxonomy.sectors.{$sector}", [], $locale))->not->toBe("taxonomy.sectors.{$sector}");
        }
    }
});
