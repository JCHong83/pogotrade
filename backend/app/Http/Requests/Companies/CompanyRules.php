<?php

namespace App\Http\Requests\Companies;

use App\Enums\CompanySize;
use Illuminate\Validation\Rule;

/** Validation rules shared by creating and updating a company. */
final class CompanyRules
{
    public const MAX_CONTACTS = 5;

    /** @return array<string, mixed> */
    public static function details(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'min:2', 'max:120'],
            'country' => [$required, Rule::in(config('taxonomy.countries'))],
            'sector' => [$required, Rule::in(config('taxonomy.sectors'))],
            'size' => ['nullable', Rule::enum(CompanySize::class)],
            'founded_year' => ['nullable', 'integer', 'min:1800', 'max:'.now()->year],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'city' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'show_contact' => ['sometimes', 'boolean'],
            // People in charge, shown to members of Pro companies.
            'contacts' => ['sometimes', 'nullable', 'array', 'max:'.self::MAX_CONTACTS],
            'contacts.*' => ['array:name,role,email,phone'],
            'contacts.*.name' => ['required', 'string', 'min:2', 'max:120'],
            'contacts.*.role' => ['nullable', 'string', 'max:120'],
            'contacts.*.email' => ['nullable', 'required_without:contacts.*.phone', 'email', 'max:255'],
            'contacts.*.phone' => ['nullable', 'required_without:contacts.*.email', 'string', 'max:64'],
        ];
    }

    /** @return array<string, mixed> */
    public static function texts(): array
    {
        return [
            'locale' => ['required_with:tagline,description', Rule::in(config('app.supported_locales'))],
            'tagline' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
