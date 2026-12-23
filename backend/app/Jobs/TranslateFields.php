<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\Product;
use App\Translation\Translator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Machine-translates fields from a company's (or product's) source language
 * into every other platform language, skipping texts the company corrected.
 */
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

        foreach ($model->machineTranslationTargets($this->fields) as $locale => $texts) {
            $translated = $translator->translate(array_values($texts), $model->sourceLocale(), $locale);

            if ($translated === null) {
                return; // no translation service: leave other languages on the fallback
            }

            foreach (array_keys($texts) as $i => $field) {
                if (isset($translated[$i])) {
                    $model->putMachineTranslation($locale, $field, $translated[$i]);
                }
            }
        }

        $model->saveQuietly();
    }
}
