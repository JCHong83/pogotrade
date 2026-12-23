<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    $this->withHeader('Referer', 'http://localhost:3000');
    $this->user = User::factory()->create();
    $this->company = Company::factory()->pro()->ownedBy($this->user)->create(['source_locale' => 'it', 'sector' => 'furniture_home']);
    $this->actingAs($this->user);
});

it('creates a product in the company language and translates it', function () {
    $this->postJson("/api/v1/manage/companies/{$this->company->id}/products", [
        'name' => 'Sedia Classica',
        'description' => 'Sedia in legno di noce.',
    ])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'sedia-classica')
        ->assertJsonPath('data.sector', 'furniture_home')
        ->assertJsonPath('data.translations.name.it', 'Sedia Classica')
        ->assertJsonPath('data.translations.name.ko', '[KO] Sedia Classica')
        ->assertJsonPath('data.translation_status.ko.name', 'machine');
});

it('updates a translation without touching the original', function () {
    $product = Product::factory()->for($this->company)->create(['name' => ['it' => 'Tavolo'], 'slug' => 'tavolo']);

    $this->patchJson("/api/v1/manage/products/{$product->id}", ['locale' => 'en', 'name' => 'Table'])
        ->assertOk()
        ->assertJsonPath('data.translations.name.en', 'Table')
        ->assertJsonPath('data.translations.name.it', 'Tavolo')
        ->assertJsonPath('data.translation_status.en.name', 'edited')
        ->assertJsonPath('data.slug', 'tavolo');
});

it('does not allow removing the original product name', function () {
    $product = Product::factory()->for($this->company)->create(['name' => ['it' => 'Tavolo']]);

    $this->patchJson("/api/v1/manage/products/{$product->id}", ['locale' => 'it', 'name' => ''])
        ->assertJsonValidationErrors('name');
});

it('renames the slug when the original name changes', function () {
    $product = Product::factory()->for($this->company)->create(['name' => ['it' => 'Tavolo'], 'slug' => 'tavolo']);

    $this->patchJson("/api/v1/manage/products/{$product->id}", ['locale' => 'it', 'name' => 'Tavolo Grande'])
        ->assertJsonPath('data.slug', 'tavolo-grande');
});

it('blocks products of other companies', function () {
    $other = Product::factory()->create();

    $this->patchJson("/api/v1/manage/products/{$other->id}", ['sector' => 'other'])->assertForbidden();
    $this->deleteJson("/api/v1/manage/products/{$other->id}")->assertForbidden();
    $this->postJson("/api/v1/manage/companies/{$other->company_id}/products", ['name' => 'X'])->assertForbidden();
});

it('deletes a product', function () {
    $product = Product::factory()->for($this->company)->create();

    $this->deleteJson("/api/v1/manage/products/{$product->id}")->assertNoContent();
    expect(Product::count())->toBe(0);
});

it('caps the number of products per company', function () {
    config(['plans.max_products' => 2]);
    Product::factory()->count(2)->for($this->company)->create();

    $this->postJson("/api/v1/manage/companies/{$this->company->id}/products", ['name' => 'Tavolo'], ['Accept-Language' => 'it'])
        ->assertJsonValidationErrors(['name' => __('api.too_many_products', ['max' => 2], 'it')]);
});
