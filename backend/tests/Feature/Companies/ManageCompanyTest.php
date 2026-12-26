<?php

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;

beforeEach(fn () => $this->withHeader('Referer', 'http://localhost:3000'));

$valid = fn (array $overrides = []) => array_merge([
    'name' => 'Hanbit Electronics',
    'country' => 'KR',
    'sector' => 'electronics',
    'size' => '51-250',
    'source_locale' => 'ko',
], $overrides);

it('creates a company with the creator as owner', function () use ($valid) {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/manage/companies', $valid())
        ->assertCreated()
        ->assertJsonPath('data.slug', 'hanbit-electronics')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.role', 'owner')
        ->assertJsonPath('data.source_locale', 'ko');

    expect(Company::first()->roleOf($user))->toBe(CompanyRole::Owner);
});

it('caps how many companies one person can belong to when creating another', function () use ($valid) {
    config(['plans.max_companies_per_user' => 2]);
    $user = User::factory()->create();
    Company::factory()->count(2)->ownedBy($user)->create();

    $this->actingAs($user)->postJson('/api/v1/manage/companies', $valid())
        ->assertJsonValidationErrors(['name' => __('api.too_many_companies', ['max' => 2])]);
});

it('requires a verified email to create a company', function () use ($valid) {
    $this->actingAs(User::factory()->unverified()->create())
        ->postJson('/api/v1/manage/companies', $valid())
        ->assertForbidden();
});

it('validates the company details', function (array $overrides, string $field) use ($valid) {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/manage/companies', $valid($overrides))
        ->assertJsonValidationErrors($field);
})->with([
    'country outside Korea/Europe' => [['country' => 'US'], 'country'],
    'unknown sector' => [['sector' => 'mining'], 'sector'],
    'unsupported language' => [['source_locale' => 'sv'], 'source_locale'],
    'bad size' => [['size' => '7'], 'size'],
]);

it('avoids reserved and duplicate slugs', function () {
    Company::factory()->create(['name' => 'Acme']);

    expect(Company::factory()->create(['name' => 'Acme'])->slug)->toStartWith('acme-')
        ->and(Company::factory()->create(['name' => 'New'])->slug)->toBe('new-company');
});

it('machine-translates source texts into the other languages', function () {
    $user = User::factory()->create();
    $company = Company::factory()->pro()->ownedBy($user)->create(['source_locale' => 'ko']);

    $this->actingAs($user)->patchJson("/api/v1/manage/companies/{$company->id}", [
        'locale' => 'ko',
        'tagline' => '최고의 부품',
    ])->assertOk();

    $company->refresh();
    expect($company->getTranslation('tagline', 'ko'))->toBe('최고의 부품')
        ->and($company->getTranslation('tagline', 'de'))->toBe('[DE] 최고의 부품')
        ->and($company->translationStatus('de', 'tagline')?->value)->toBe('machine')
        ->and($company->translationStatus('ko', 'tagline')?->value)->toBe('original');
});

it('keeps corrected translations when the source changes', function () {
    $user = User::factory()->create();
    $company = Company::factory()->pro()->ownedBy($user)->create(['source_locale' => 'en']);
    $url = "/api/v1/manage/companies/{$company->id}";

    $this->actingAs($user)->patchJson($url, ['locale' => 'en', 'tagline' => 'Best parts']);
    $this->patchJson($url, ['locale' => 'de', 'tagline' => 'Die besten Teile'])
        ->assertJsonPath('data.translation_status.de.tagline', 'edited');
    $this->patchJson($url, ['locale' => 'en', 'tagline' => 'The best parts']);

    $company->refresh();
    expect($company->getTranslation('tagline', 'de'))->toBe('Die besten Teile')
        ->and($company->getTranslation('tagline', 'fr'))->toBe('[FR] The best parts');
});

it('only marks the fields that actually changed as edited', function () {
    $user = User::factory()->create();
    $company = Company::factory()->pro()->ownedBy($user)->create(['source_locale' => 'en']);
    $url = "/api/v1/manage/companies/{$company->id}";

    $this->actingAs($user)->patchJson($url, ['locale' => 'en', 'tagline' => 'Best parts', 'description' => 'We make parts.']);
    // The editor sends every field of the language, even the untouched machine translation.
    $this->patchJson($url, ['locale' => 'de', 'tagline' => 'Die besten Teile', 'description' => '[DE] We make parts.'])
        ->assertJsonPath('data.translation_status.de.tagline', 'edited')
        ->assertJsonPath('data.translation_status.de.description', 'machine');
});

it('hands a cleared translation back to machine translation', function () {
    $user = User::factory()->create();
    $company = Company::factory()->pro()->ownedBy($user)->create(['source_locale' => 'en']);
    $url = "/api/v1/manage/companies/{$company->id}";

    $this->actingAs($user)->patchJson($url, ['locale' => 'en', 'tagline' => 'Best parts']);
    $this->patchJson($url, ['locale' => 'it', 'tagline' => 'Ottimi pezzi']);
    $this->patchJson($url, ['locale' => 'it', 'tagline' => '']);

    $company->refresh();
    expect($company->getTranslation('tagline', 'it'))->toBe('[IT] Best parts')
        ->and($company->translationStatus('it', 'tagline')?->value)->toBe('machine');
});

it('removes machine translations when the source text is cleared', function () {
    $user = User::factory()->create();
    $company = Company::factory()->ownedBy($user)->create(['source_locale' => 'en']);
    $url = "/api/v1/manage/companies/{$company->id}";

    $this->actingAs($user)->patchJson($url, ['locale' => 'en', 'tagline' => 'Best parts']);
    $this->patchJson($url, ['locale' => 'en', 'tagline' => '']);

    expect($company->refresh()->getTranslations('tagline'))->toBe([]);
});

it('requires a description in the source language to publish', function () {
    $user = User::factory()->create();
    $company = Company::factory()->ownedBy($user)->create(['source_locale' => 'en']);
    $url = "/api/v1/manage/companies/{$company->id}";

    $this->actingAs($user)->patchJson($url, ['status' => 'published'], ['Accept-Language' => 'ko'])
        ->assertJsonValidationErrors(['status' => __('api.publish_requires_description', [], 'ko')]);

    $this->patchJson($url, ['locale' => 'en', 'description' => 'We make parts.', 'status' => 'published'])
        ->assertOk()
        ->assertJsonPath('data.status', 'published');

    expect($company->refresh()->published_at)->not->toBeNull();
});

it('limits who can see and change a company', function () {
    $company = Company::factory()->create();
    $member = User::factory()->create();
    $company->members()->attach($member, ['role' => CompanyRole::Member->value]);
    $url = "/api/v1/manage/companies/{$company->id}";

    $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
    $this->actingAs($member)->getJson($url)->assertOk()->assertJsonPath('data.role', 'member');
    $this->actingAs($member)->patchJson($url, ['name' => 'Taken over'])->assertForbidden();
    $this->actingAs($member)->deleteJson($url)->assertForbidden();
});

it('lists my companies and lets the owner delete one', function () {
    $user = User::factory()->create();
    $company = Company::factory()->ownedBy($user)->create();
    Company::factory()->create(); // someone else's

    $this->actingAs($user)->getJson('/api/v1/manage/companies')->assertJsonCount(1, 'data');
    $this->deleteJson("/api/v1/manage/companies/{$company->id}")->assertNoContent();

    expect(Company::count())->toBe(1);
});
