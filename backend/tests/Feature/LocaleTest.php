<?php

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware('api')->post('/api/_test/validate', function () {
        request()->validate(['email' => 'required']);

        return ['locale' => App::getLocale()];
    });
});

it('uses the locale from the Accept-Language header', function (string $header, string $expected) {
    $this->postJson('/api/_test/validate', ['email' => 'x'], ['Accept-Language' => $header])
        ->assertOk()
        ->assertJson(['locale' => $expected])
        ->assertHeader('Content-Language', $expected);
})->with([
    'korean' => ['ko-KR,ko;q=0.9', 'ko'],
    'polish' => ['pl', 'pl'],
    'portuguese (Brazil)' => ['pt-BR', 'pt'],
    'japanese' => ['ja-JP,ja;q=0.9,en;q=0.8', 'ja'],
    'thai' => ['th-TH', 'th'],
    'filipino' => ['fil-PH,fil;q=0.9', 'fil'],
    'tagalog, the older code for Filipino' => ['tl-PH,en;q=0.5', 'fil'],
    'unsupported falls back to first match' => ['sv-SE, de;q=0.8', 'de'],
]);

it('falls back to English without a supported language', function () {
    $this->postJson('/api/_test/validate', ['email' => 'x'], ['Accept-Language' => 'sv-SE'])
        ->assertJson(['locale' => 'en']);

    $this->postJson('/api/_test/validate', ['email' => 'x'])
        ->assertJson(['locale' => 'en']);
});

it('returns validation messages in the user language', function () {
    $this->postJson('/api/_test/validate', [], ['Accept-Language' => 'it'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', __('validation.required', ['attribute' => 'email'], 'it'));

    expect(__('validation.required', [], 'it'))->not->toBe(__('validation.required', [], 'en'));
});

it('has every supported locale installed', function () {
    foreach (config('app.supported_locales') as $locale) {
        expect(lang_path("{$locale}/validation.php"))->toBeFile();
    }
});

it('localizes authentication errors', function () {
    $this->getJson('/api/v1/user', ['Accept-Language' => 'ko'])
        ->assertUnauthorized()
        ->assertHeader('Content-Language', 'ko')
        ->assertJson(['message' => __('api.unauthenticated', [], 'ko')]);
});

it('has our API messages in every supported locale', function () {
    foreach (config('app.supported_locales') as $locale) {
        expect(lang_path("{$locale}/api.php"))->toBeFile();
    }
});
