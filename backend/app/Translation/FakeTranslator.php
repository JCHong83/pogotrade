<?php

namespace App\Translation;

/** Local development: marks text with the target language instead of translating it. */
class FakeTranslator implements Translator
{
    public function translate(array $texts, string $from, string $to): ?array
    {
        return array_map(fn (string $text) => '['.strtoupper($to).'] '.$text, $texts);
    }

    /** Can't detect languages: always translates (source unknown). */
    public function translateDetecting(string $text, string $to): ?array
    {
        return ['text' => '['.strtoupper($to).'] '.$text, 'source' => null];
    }
}
