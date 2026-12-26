<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\Product;
use App\Translation\Translator;
use App\Translation\UnsupportedLanguage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Machine-translates fields from a company's (or product's) source language
 * into every other platform language, skipping texts the company corrected.
 */
#[DeleteWhenMissingModels]
class TranslateFields implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    /** @param  list<string>  $fields */
    public function __construct(public Company|Product $model, public array $fields) {}

    public function handle(Translator $translator): void
    {
        $model = $this->model->fresh();
        if (! $model) {
            return; // deleted meanwhile
        }

        // 1. Call the translation service (slow: one request per language)
        //    without holding anything, working from a snapshot of the source text.
        $targets = $model->machineTranslationTargets($this->fields);
        if ($targets === []) {
            return; // everything is translated from the current text already
        }
        $results = [];

        foreach ($targets as $locale => $texts) {
            try {
                $translated = $translator->translate(array_values($texts), $model->sourceLocale(), $locale);
            } catch (UnsupportedLanguage $e) {
                // This language falls back to the original; the others still get translated.
                Log::warning('Machine translation skipped a language', ['locale' => $locale, 'error' => $e->getMessage()]);

                continue;
            }

            if ($translated === null) {
                return; // no translation service: leave other languages on the fallback
            }

            foreach (array_keys($texts) as $i => $field) {
                if (isset($translated[$i])) {
                    $results[$locale][$field] = $translated[$i];
                }
            }
        }

        // 2. Apply the results to the current row, locked, so edits saved while
        //    the service was working (new original text, corrections) are kept.
        $updated = DB::transaction(function () use ($targets, $results) {
            $current = $this->model->newQuery()->lockForUpdate()->find($this->model->getKey());
            if (! $current) {
                return;
            }

            foreach ($results as $locale => $texts) {
                foreach ($texts as $field => $text) {
                    // The original changed meanwhile: its own job translates the new text.
                    if ($current->getTranslation($field, $current->sourceLocale(), false) !== $targets[$locale][$field]) {
                        continue;
                    }
                    $current->putMachineTranslation($locale, $field, $text, $targets[$locale][$field]);
                }
            }

            $current->saveQuietly();

            return $current;
        });

        // Saved quietly (no events): update the directory search with the new languages.
        $company = $updated instanceof Product ? $updated->company : $updated;
        $company?->searchable();
    }
}
