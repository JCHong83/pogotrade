<?php

namespace App\Translation;

/** Local development: marks text with the target language instead of translating it. */
class FakeTranslator implements Translator
{
    public function translate(array $texts, string $from, string $to): ?array
    {
        return array_map(fn (string $text) => '['.strtoupper($to).'] '.$text, $texts);
    }
}
