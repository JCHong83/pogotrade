<?php

namespace App\Translation;

use Illuminate\Support\Facades\Http;

class DeepLTranslator implements Translator
{
    /** DeepL's codes where they differ from ours: it calls Filipino "Tagalog". */
    private const CODES = ['fil' => 'TL'];

    /** DeepL wants a regional variant for some target languages. */
    private const TARGETS = ['en' => 'EN-GB', 'pt' => 'PT-PT'] + self::CODES;

    public function __construct(private string $key) {}

    public function translate(array $texts, string $from, string $to): ?array
    {
        if ($texts === []) {
            return [];
        }

        $translations = $this->request($texts, $to, $from, 30);

        return array_map(fn (array $t) => $t['text'], $translations);
    }

    public function translateDetecting(string $text, string $to): ?array
    {
        // Chat: someone is waiting, so give up sooner than for profile texts.
        $translation = $this->request([$text], $to, null, 10)[0] ?? null;
        if ($translation === null) {
            return null;
        }

        $source = $translation['detected_source_language'] ?? null;

        return ['text' => $translation['text'], 'source' => $source ? self::ourCode($source) : null];
    }

    /**
     * @param  list<string>  $texts
     * @return list<array{text: string, detected_source_language?: string}>
     */
    private function request(array $texts, string $to, ?string $from, int $timeout): array
    {
        // Free-plan keys end in ":fx" and use a different host.
        $host = str_ends_with($this->key, ':fx') ? 'https://api-free.deepl.com' : 'https://api.deepl.com';

        $response = Http::withHeaders(['Authorization' => "DeepL-Auth-Key {$this->key}"])
            ->timeout($timeout)
            ->retry(3, 1000, throw: false)
            ->post("{$host}/v2/translate", array_filter([
                'text' => $texts,
                // Without a source language, DeepL detects it.
                'source_lang' => $from ? (self::CODES[$from] ?? strtoupper($from)) : null,
                'target_lang' => self::TARGETS[$to] ?? strtoupper($to),
                'preserve_formatting' => true,
            ], fn ($value) => $value !== null));

        // 400: DeepL refused this request, e.g. a language it doesn't offer.
        if ($response->status() === 400) {
            throw new UnsupportedLanguage("DeepL refused {$from}→{$to}: ".$response->json('message', $response->body()));
        }
        $response->throw();

        return $response->json('translations', []);
    }

    /** Our language code for one DeepL reports ("EN-GB" → "en", "TL" → "fil"). */
    private static function ourCode(string $deepl): string
    {
        $base = strtoupper(explode('-', $deepl)[0]);

        return array_search($base, self::CODES, true) ?: strtolower($base);
    }
}
