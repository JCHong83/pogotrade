<?php

namespace App\Translation;

/** No translation service configured: pages fall back to the source language. */
class NullTranslator implements Translator
{
    public function translate(array $texts, string $from, string $to): ?array
    {
        return null;
    }

    public function translateDetecting(string $text, string $to): ?array
    {
        return null;
    }
}
