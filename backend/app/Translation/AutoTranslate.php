<?php

namespace App\Translation;

use App\Jobs\TranslateFields;
use App\Models\Company;
use App\Models\Product;
use App\Plans\Plan;

/**
 * After a company edits its texts: machine-translate them into the other
 * languages when its plan includes translation (Pro). Otherwise the outdated
 * machine translations of the changed texts are dropped, so every language
 * shows the company's own text; corrections the company wrote stay.
 */
class AutoTranslate
{
    /** @param  list<string>  $fields */
    public static function after(Company|Product $model, array $fields): void
    {
        if (! $fields) {
            return;
        }

        $company = $model instanceof Product ? $model->company : $model;

        if (Plan::for($company)->allows('translation')) {
            TranslateFields::dispatch($model, $fields);

            return;
        }

        foreach ($fields as $field) {
            $model->forgetMachineTranslations($field);
        }
        $model->save();
    }

    /** Translate everything a company has, e.g. right after it upgrades. */
    public static function everything(Company $company): void
    {
        TranslateFields::dispatch($company, $company->translatable);
        foreach ($company->products as $product) {
            TranslateFields::dispatch($product, $product->translatable);
        }
    }
}
