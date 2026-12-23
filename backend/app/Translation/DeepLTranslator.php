<?php

namespace App\Translation;

use Illuminate\Support\Facades\Http;

class DeepLTranslator implements Translator
{
    /** DeepL wants a regional variant for some target languages. */
    private const TARGETS = ['en' => 'EN-GB', 'pt' => 'PT-PT'];

    public function __construct(private string $key) {}

    public function translate(array $texts, string $from, string $to): ?array
    {
        if ($texts === []) {
            return [];
        }

        // Free-plan keys end in ":fx" and use a different host.
        $host = str_ends_with($this->key, ':fx') ? 'https://api-free.deepl.com' : 'https://api.deepl.com';

        $response = Http::withHeaders(['Authorization' => "DeepL-Auth-Key {$this->key}"])
            ->timeout(30)
            ->retry(3, 1000, throw: false)
            ->post("{$host}/v2/translate", [
                'text' => $texts,
                'source_lang' => strtoupper($from),
                'target_lang' => self::TARGETS[$to] ?? strtoupper($to),
                'preserve_formatting' => true,
            ]);

        $response->throw();

        /** @var list<array{text: string}> $translations */
        $translations = $response->json('translations', []);

        return array_map(fn (array $t) => $t['text'], $translations);
    }
}
