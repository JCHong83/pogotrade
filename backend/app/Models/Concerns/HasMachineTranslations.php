<?php

namespace App\Models\Concerns;

use App\Enums\TranslationStatus;
use Spatie\Translatable\HasTranslations;

/**
 * Translatable fields written in one source language and machine-translated
 * into the others. Each field/language pair records where its text came from
 * (see TranslationStatus), so company corrections are never overwritten.
 *
 * Models using this need: a `translation_status` JSON column cast to array,
 * a `$translatable` property, and sourceLocale().
 */
trait HasMachineTranslations
{
    use HasTranslations;

    abstract public function sourceLocale(): string;

    public function translationStatus(string $locale, string $field): ?TranslationStatus
    {
        $value = $this->translation_status[$locale][$field] ?? null;

        return $value ? TranslationStatus::from($value) : null;
    }

    public function setTranslationStatus(string $locale, string $field, ?TranslationStatus $status): void
    {
        $all = $this->translation_status ?? [];

        if ($status) {
            $all[$locale][$field] = $status->value;
        } else {
            unset($all[$locale][$field]);
            if (empty($all[$locale])) {
                unset($all[$locale]);
            }
        }

        $this->translation_status = $all;
    }

    /**
     * Write text for one language. In the source language this is the original;
     * in any other language it is a correction (an empty value hands that
     * language back to machine translation).
     *
     * @param  array<string, string|null>  $values
     * @return list<string> fields that need (re-)translating
     */
    public function writeTranslations(string $locale, array $values): array
    {
        $needsTranslation = [];

        foreach ($values as $field => $value) {
            $value = is_string($value) ? trim($value) : null;
            $value = $value === '' ? null : $value;
            $current = $this->getTranslation($field, $locale, false) ?: null;

            if ($locale === $this->sourceLocale()) {
                if ($value === $current) {
                    continue;
                }
                $this->putTranslation($locale, $field, $value, TranslationStatus::Original);

                if ($value === null) {
                    $this->forgetMachineTranslations($field);
                } else {
                    $needsTranslation[] = $field;
                }
            } elseif ($value === $current) {
                // Unchanged (e.g. sent along with another field): keep its status.
                continue;
            } elseif ($value === null) {
                $this->putTranslation($locale, $field, null, null);
                $needsTranslation[] = $field;
            } else {
                $this->putTranslation($locale, $field, $value, TranslationStatus::Edited);
            }
        }

        return array_values(array_unique($needsTranslation));
    }

    /**
     * Languages and fields that machine translation should fill, with the source text.
     *
     * @param  list<string>  $fields
     * @return array<string, array<string, string>> locale => [field => source text]
     */
    public function machineTranslationTargets(array $fields): array
    {
        $targets = [];

        foreach (config('app.supported_locales') as $locale) {
            if ($locale === $this->sourceLocale()) {
                continue;
            }

            foreach ($fields as $field) {
                $source = $this->getTranslation($field, $this->sourceLocale(), false);

                if ($source && $this->translationStatus($locale, $field) !== TranslationStatus::Edited) {
                    $targets[$locale][$field] = $source;
                }
            }
        }

        return $targets;
    }

    public function putMachineTranslation(string $locale, string $field, string $text): void
    {
        // A correction may have arrived while the translation was running.
        if ($this->translationStatus($locale, $field) !== TranslationStatus::Edited) {
            $this->putTranslation($locale, $field, $text, TranslationStatus::Machine);
        }
    }

    /** Text in the requested language, falling back to the source language. */
    public function localized(string $field, string $locale): ?string
    {
        return ($this->getTranslation($field, $locale, false) ?: null)
            ?? ($this->getTranslation($field, $this->sourceLocale(), false) ?: null);
    }

    public function isMachineTranslated(string $field, string $locale): bool
    {
        return $this->translationStatus($locale, $field) === TranslationStatus::Machine;
    }

    private function putTranslation(string $locale, string $field, ?string $value, ?TranslationStatus $status): void
    {
        if ($value === null) {
            $this->forgetTranslation($field, $locale);
        } else {
            $this->setTranslation($field, $locale, $value);
        }

        $this->setTranslationStatus($locale, $field, $status);
    }

    /** Drop machine translations of a field (e.g. its original changed and won't be re-translated now). */
    public function forgetMachineTranslations(string $field): void
    {
        foreach (config('app.supported_locales') as $locale) {
            if ($this->translationStatus($locale, $field) === TranslationStatus::Machine) {
                $this->putTranslation($locale, $field, null, null);
            }
        }
    }
}
