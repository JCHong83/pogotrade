<?php

namespace App\Http\Resources\Companies;

use App\Models\Company;
use App\Models\Product;
use Illuminate\Support\Facades\App;

trait Localizes
{
    /**
     * Fields in the request language (falling back to the source language),
     * plus which of them are machine translations.
     *
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    protected function localizedFields(Company|Product $model, array $fields): array
    {
        $locale = App::getLocale();
        $data = [];

        foreach ($fields as $field) {
            $data[$field] = $model->localized($field, $locale);
            $data['machine_translated'][$field] = $model->isMachineTranslated($field, $locale);
        }

        return $data;
    }

    /** @return array{key: string, label: string}|null */
    protected function sector(?string $key): ?array
    {
        return $key ? ['key' => $key, 'label' => __("taxonomy.sectors.{$key}")] : null;
    }
}
