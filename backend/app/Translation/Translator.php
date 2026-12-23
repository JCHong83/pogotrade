<?php

namespace App\Translation;

interface Translator
{
    /**
     * Translate several texts from one language to another.
     *
     * @param  list<string>  $texts
     * @return list<string>|null the translations in the same order, or null if unavailable
     */
    public function translate(array $texts, string $from, string $to): ?array;
}
