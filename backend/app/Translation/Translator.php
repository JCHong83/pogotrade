<?php

namespace App\Translation;

interface Translator
{
    /**
     * Translate several texts from one language to another.
     *
     * @param  list<string>  $texts
     * @return list<string>|null the translations in the same order, or null if unavailable
     *
     * @throws UnsupportedLanguage when the service refuses this language pair
     */
    public function translate(array $texts, string $from, string $to): ?array;

    /**
     * Translate one text whose language isn't known (chat messages).
     *
     * @return array{text: string, source: ?string}|null the translation and the detected
     *                                                   source language (lowercase, e.g. "de"), or null if unavailable
     *
     * @throws UnsupportedLanguage when the service refuses this target language
     */
    public function translateDetecting(string $text, string $to): ?array;
}
