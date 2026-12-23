<?php

use App\Enums\TranslationStatus;
use App\Jobs\TranslateFields;
use App\Models\Company;
use App\Translation\Translator;

/** A translator that runs $during on its first call, like an edit saved while DeepL is working. */
function translatorWithEditDuring(Closure $during): Translator
{
    return new class($during) implements Translator
    {
        private bool $called = false;

        public function __construct(private Closure $during) {}

        public function translate(array $texts, string $from, string $to): ?array
        {
            if (! $this->called) {
                $this->called = true;
                ($this->during)();
            }

            return array_map(fn ($text) => '['.strtoupper($to).'] '.$text, $texts);
        }
    };
}

it('keeps a correction saved while the translation was running', function () {
    $company = Company::factory()->published()->create();

    $translator = translatorWithEditDuring(function () use ($company) {
        $edit = Company::find($company->id);
        $edit->writeTranslations('de', ['description' => 'Von Hand korrigiert']);
        $edit->save();
    });

    (new TranslateFields($company, ['description']))->handle($translator);

    $company->refresh();
    expect($company->getTranslation('description', 'de'))->toBe('Von Hand korrigiert')
        ->and($company->translationStatus('de', 'description'))->toBe(TranslationStatus::Edited)
        ->and($company->translationStatus('fr', 'description'))->toBe(TranslationStatus::Machine);
});

it('keeps a new original text saved while the translation was running', function () {
    $company = Company::factory()->published()->create();

    $translator = translatorWithEditDuring(function () use ($company) {
        $edit = Company::find($company->id);
        $edit->writeTranslations('en', ['description' => 'The new description']);
        $edit->save();
    });

    (new TranslateFields($company, ['description']))->handle($translator);

    $company->refresh();
    expect($company->getTranslation('description', 'en'))->toBe('The new description')
        // Translations of the old text are dropped; the new text's own job fills them.
        ->and($company->getTranslation('description', 'fr', false))->toBe('');
});
