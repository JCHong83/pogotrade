<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * URL slugs that work for every platform language. Latin scripts are
 * transliterated by Str::slug; Hangul, which it would drop entirely, is first
 * romanized (Revised Romanization of Korean), e.g. "삼성전자" → "samseongjeonja".
 */
final class Slug
{
    private const INITIALS = ['g', 'kk', 'n', 'd', 'tt', 'r', 'm', 'b', 'pp', 's', 'ss', '', 'j', 'jj', 'ch', 'k', 't', 'p', 'h'];

    private const VOWELS = ['a', 'ae', 'ya', 'yae', 'eo', 'e', 'yeo', 'ye', 'o', 'wa', 'wae', 'oe', 'yo', 'u', 'wo', 'we', 'wi', 'yu', 'eu', 'ui', 'i'];

    /** Final consonant at the end of a word or before another consonant. */
    private const FINALS = ['', 'k', 'k', 'k', 'n', 'n', 'n', 't', 'l', 'k', 'm', 'l', 'l', 'l', 'p', 'l', 'm', 'p', 'p', 't', 't', 'ng', 't', 't', 'k', 't', 'p', 't'];

    /** Final consonant carried over to a following vowel (한국어 → hangugeo). */
    private const FINALS_BEFORE_VOWEL = ['', 'g', 'kk', 'ks', 'n', 'nj', 'n', 'd', 'r', 'lg', 'lm', 'lb', 'ls', 'lt', 'lp', 'r', 'm', 'b', 'ps', 's', 'ss', 'ng', 'j', 'ch', 'k', 't', 'p', ''];

    private const SILENT_INITIAL = 11; // ㅇ

    private const RIEUL = 5; // ㄹ as an initial

    private const RIEUL_FINAL = 8; // ㄹ as a final

    /** Korean legal-form markers ("Co., Ltd." etc.), left out of slugs: (주)한빛 → hanbit. */
    private const LEGAL_FORMS = '/\((주|유|사|재)\)|[㈜㈲]|주식회사|유한회사|유한책임회사|합자회사|합명회사/u';

    public static function make(string $text, string $fallback): string
    {
        $text = (string) preg_replace(self::LEGAL_FORMS, ' ', $text);

        return Str::slug(self::romanizeHangul($text)) ?: $fallback;
    }

    public static function romanizeHangul(string $text): string
    {
        $chars = mb_str_split($text);
        $syllables = array_map(self::decompose(...), $chars);
        $out = '';

        foreach ($chars as $i => $char) {
            $syllable = $syllables[$i];
            if ($syllable === null) {
                $out .= $char;

                continue;
            }

            [$initial, $vowel, $final] = $syllable;
            $previous = $syllables[$i - 1] ?? null;
            $next = $syllables[$i + 1] ?? null;

            // ㄹ after a ㄹ final is written "l" (달러 → dalleo).
            $out .= $initial === self::RIEUL && $previous && $previous[2] === self::RIEUL_FINAL
                ? 'l'
                : self::INITIALS[$initial];
            $out .= self::VOWELS[$vowel];
            $out .= $next && $next[0] === self::SILENT_INITIAL
                ? self::FINALS_BEFORE_VOWEL[$final]
                : self::FINALS[$final];
        }

        return $out;
    }

    /** @return array{int, int, int}|null initial, vowel and final indexes of a Hangul syllable */
    private static function decompose(string $char): ?array
    {
        $code = mb_ord($char) - 0xAC00;
        if ($code < 0 || $code > 11171) {
            return null;
        }

        return [intdiv($code, 588), intdiv($code % 588, 28), $code % 28];
    }
}
