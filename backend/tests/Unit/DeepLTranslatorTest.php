<?php

use App\Translation\DeepLTranslator;
use App\Translation\UnsupportedLanguage;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

it('calls the DeepL free API with regional targets', function () {
    Http::fake(['api-free.deepl.com/*' => Http::response(['translations' => [['text' => 'Olá'], ['text' => 'Mundo']]])]);

    $result = (new DeepLTranslator('abc:fx'))->translate(['Hello', 'World'], 'en', 'pt');

    expect($result)->toBe(['Olá', 'Mundo']);
    Http::assertSent(fn ($request) => $request->url() === 'https://api-free.deepl.com/v2/translate'
        && $request['target_lang'] === 'PT-PT'
        && $request['source_lang'] === 'EN'
        && $request->hasHeader('Authorization', 'DeepL-Auth-Key abc:fx'));
});

it('uses the paid host for paid keys', function () {
    Http::fake(['api.deepl.com/*' => Http::response(['translations' => [['text' => '안녕']]])]);

    expect((new DeepLTranslator('paid-key'))->translate(['Hi'], 'en', 'ko'))->toBe(['안녕']);
});

it('uses DeepL\'s code for Filipino and maps detected languages back to ours', function () {
    Http::fake(['api.deepl.com/*' => Http::response(['translations' => [['text' => 'Kumusta', 'detected_source_language' => 'TL']]])]);
    $deepl = new DeepLTranslator('paid-key');

    expect($deepl->translate(['Hello'], 'fil', 'ja'))->toBe(['Kumusta'])
        ->and($deepl->translateDetecting('Kumusta', 'en'))->toBe(['text' => 'Kumusta', 'source' => 'fil']);
    Http::assertSent(fn ($request) => ($request['source_lang'] ?? null) === 'TL' && $request['target_lang'] === 'JA');

    Http::fake(['api.deepl.com/*' => Http::response(['translations' => [['text' => 'Hi']]])]);
    $deepl->translate(['Kumusta'], 'en', 'fil');
    Http::assertSent(fn ($request) => ($request['target_lang'] ?? null) === 'TL');
});

it('reports a refused language instead of failing like an outage', function () {
    Http::fake(['api.deepl.com/*' => Http::response(['message' => 'Value for \'target_lang\' not supported.'], 400)]);

    (new DeepLTranslator('paid-key'))->translate(['Hello'], 'en', 'fil');
})->throws(UnsupportedLanguage::class, 'not supported');
