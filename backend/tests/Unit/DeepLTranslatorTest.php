<?php

use App\Translation\DeepLTranslator;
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
