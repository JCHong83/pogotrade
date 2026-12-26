<?php

namespace App\Imports;

use App\Enums\CompanyOrigin;
use App\Enums\CompanySize;
use App\Enums\CompanyStatus;
use App\Jobs\TranslateFields;
use App\Models\Company;
use App\Models\ImportSuppression;
use App\Support\Domain;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Creates or updates one company from an import record (see docs/imports.md).
 *
 * Records are matched by source + external_id, then by website domain. Imported
 * profiles are public straight away and unowned. Once a company is claimed its
 * team owns the data: later imports never change it.
 */
class CompanyImporter
{
    /** Language a company writes in, when the record doesn't say. */
    private const COUNTRY_LOCALES = [
        'KR' => 'ko', 'JP' => 'ja', 'TH' => 'th', 'DE' => 'de', 'AT' => 'de', 'CH' => 'de', 'LI' => 'de', 'IT' => 'it', 'SM' => 'it',
        'FR' => 'fr', 'MC' => 'fr', 'LU' => 'fr', 'ES' => 'es', 'PT' => 'pt', 'NL' => 'nl', 'PL' => 'pl',
    ];

    private const DETAILS = [
        'name', 'country', 'sector', 'size', 'founded_year', 'website', 'email', 'phone', 'city',
        'address', 'registration_number',
    ];

    /**
     * Mailbox names of business addresses (info@, sales@, kontakt@ …) in the launch
     * languages. Other addresses usually name a person (jan.kowalski@): imports
     * leave them out (data minimisation), unless the source's entry in
     * config/imports.php sets `personal_emails` (a public register where publishing
     * them is the norm, as assessed for that source).
     */
    private const ROLE_MAILBOXES = [
        'info', 'information', 'contact', 'contacts', 'kontakt', 'contacto', 'contatto', 'contato', 'contatti', 'kontakty',
        'hello', 'hallo', 'hi', 'mail', 'email', 'office', 'buero', 'büro', 'bureau', 'biuro', 'kantoor', 'ufficio', 'oficina', 'escritorio', 'secretariaat', 'sekretariat', 'segreteria',
        'sales', 'vertrieb', 'verkauf', 'ventes', 'vente', 'ventas', 'vendite', 'vendas', 'verkoop', 'sprzedaz', 'handel',
        'export', 'import', 'trade', 'trading', 'business', 'biz', 'bd', 'partner', 'partners', 'partnership', 'b2b',
        'order', 'orders', 'bestellung', 'commande', 'commandes', 'pedidos', 'ordini', 'zamowienia', 'bestellingen',
        'service', 'support', 'help', 'customerservice', 'kundenservice', 'klantenservice', 'servizioclienti', 'atencion', 'obsluga',
        'marketing', 'press', 'presse', 'media', 'pr', 'admin', 'webmaster', 'team', 'general', 'reception', 'enquiries', 'enquiry', 'inquiries', 'inquiry',
        'purchasing', 'einkauf', 'achats', 'compras', 'acquisti', 'zakupy', 'inkoop', 'procurement',
    ];

    public function __construct(private string $source, private bool $translate = false) {}

    /** info@, sales.eu@, export2@ …: a mailbox of the business rather than of a person. */
    public static function isRoleAddress(string $email): bool
    {
        $local = mb_strtolower((string) strstr($email, '@', true));
        $local = (string) preg_replace('/\+.*$/', '', $local);
        $base = (string) preg_replace('/[._-]?([a-z]{2}|\d+)$/u', '', $local); // info.de, sales-eu, export2

        return in_array($local, self::ROLE_MAILBOXES, true) || in_array($base, self::ROLE_MAILBOXES, true);
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array{result: 'created'|'updated'|'unchanged'|'skipped_claimed'|'suppressed'|'invalid', errors?: array<string, list<string>>, company?: Company}
     */
    public function import(array $record): array
    {
        $record = $this->clean($record);
        $validator = Validator::make($record, $this->rules());
        if ($validator->fails()) {
            /** @var array<string, list<string>> $errors */
            $errors = $validator->errors()->toArray();

            return ['result' => 'invalid', 'errors' => $errors];
        }

        if (isset($record['email']) && ! config("imports.sources.{$this->source}.personal_emails") && ! self::isRoleAddress($record['email'])) {
            $record['email'] = null; // also clears one stored by an earlier import
        }

        // Taken down on request: never brought back.
        if (ImportSuppression::matches($this->source, $record['external_id'], Domain::fromUrl($record['website'] ?? null))) {
            return ['result' => 'suppressed'];
        }

        $company = $this->match($record);
        if ($company?->isClaimed()) {
            return ['result' => 'skipped_claimed', 'company' => $company];
        }

        $creating = $company === null;
        $locale = $record['locale'] ?? self::COUNTRY_LOCALES[$record['country']] ?? 'en';

        $company ??= new Company;
        if ($creating) {
            $company->origin = CompanyOrigin::Imported;
            $company->status = CompanyStatus::Published;
            $company->published_at = now();
        }

        $company->import_source = $this->source;
        $company->import_ref = $record['external_id'];
        $company->source_url = $record['source_url'] ?? $company->source_url;
        $company->fill(array_intersect_key($record, array_flip(self::DETAILS)));

        // A new language for the original text: earlier texts and translations no longer apply.
        if (! $creating && $company->source_locale !== $locale) {
            $company->tagline = null;
            $company->description = null;
            $company->translation_status = null;
            $company->translation_sources = null;
        }
        $company->source_locale = $locale;

        $changedTexts = $company->writeTranslations($locale, array_intersect_key($record, array_flip(['tagline', 'description'])));

        if (! $company->isDirty()) {
            return ['result' => 'unchanged', 'company' => $company];
        }

        if (! $this->translate) {
            // Translations of the old text would be wrong now; the page falls back to the original.
            foreach ($changedTexts as $field) {
                $company->forgetMachineTranslations($field);
            }
        }

        $company->imported_at = now();
        $company->save();

        if ($this->translate && $changedTexts) {
            TranslateFields::dispatch($company, $changedTexts);
        }

        return ['result' => $creating ? 'created' : 'updated', 'company' => $company];
    }

    /** @param  array<string, mixed>  $record */
    private function match(array $record): ?Company
    {
        $bySource = Company::where('import_source', $this->source)->where('import_ref', $record['external_id'])->first();
        if ($bySource) {
            return $bySource;
        }

        $domain = Domain::fromUrl($record['website'] ?? null);
        if (! $domain || Domain::isShared($domain)) {
            return null;
        }

        // Only an unambiguous match: a group's companies may share one website. A group's
        // companies in other countries are not the same company, and a profile from this
        // source is matched by its own reference: another one with the same website is a
        // second company of the group.
        $byDomain = Company::where('website_domain', $domain)
            ->where('country', $record['country'])
            ->where(fn ($q) => $q->whereNull('import_source')->orWhere('import_source', '!=', $this->source))
            ->limit(2)->get();

        return $byDomain->count() === 1 ? $byDomain->first() : null;
    }

    /**
     * Trim strings, drop empty values and add a scheme to bare website addresses.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function clean(array $record): array
    {
        $record = array_filter(
            array_map(fn ($value) => is_string($value) ? trim($value) : $value, $record),
            fn ($value) => $value !== null && $value !== '',
        );

        if (isset($record['external_id']) && is_int($record['external_id'])) {
            $record['external_id'] = (string) $record['external_id'];
        }
        if (isset($record['country']) && is_string($record['country'])) {
            $record['country'] = strtoupper($record['country']);
        }
        if (isset($record['website']) && is_string($record['website']) && ! preg_match('#^https?://#i', $record['website'])) {
            $record['website'] = 'https://'.$record['website'];
        }

        return $record;
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'external_id' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'country' => ['required', Rule::in(config('taxonomy.countries'))],
            'sector' => ['required', Rule::in(config('taxonomy.sectors'))],
            'locale' => ['nullable', Rule::in(config('app.supported_locales'))],
            'size' => ['nullable', Rule::enum(CompanySize::class)],
            'founded_year' => ['nullable', 'integer', 'min:1800', 'max:'.now()->year],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'city' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:64'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'source_url' => ['nullable', 'url:http,https', 'max:2048'],
        ];
    }
}
