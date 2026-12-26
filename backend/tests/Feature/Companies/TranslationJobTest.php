<?php

use App\Enums\TranslationStatus;
use App\Jobs\TranslateFields;
use App\Models\Company;
use App\Translation\Translator;
use App\Translation\UnsupportedLanguage;
use Illuminate\Support\Facades\DB;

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

        public function translateDetecting(string $text, string $to): ?array
        {
            return null; // not used for company texts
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

it('sends only missing or outdated texts to the translation service', function () {
    $company = Company::factory()->published()->create(); // written in English
    $translator = new class implements Translator
    {
        /** @var list<string> */
        public array $sent = [];

        public function translate(array $texts, string $from, string $to): ?array
        {
            array_push($this->sent, ...array_map(fn ($t) => "{$to}:{$t}", $texts));

            return array_map(fn ($text) => '['.strtoupper($to).'] '.$text, $texts);
        }

        public function translateDetecting(string $text, string $to): ?array
        {
            return null; // not used for company texts
        }
    };
    $run = fn () => (new TranslateFields($company, ['tagline', 'description']))->handle($translator);

    $run();
    expect($translator->sent)->toHaveCount(22); // 11 languages × 2 texts

    // Nothing changed: nothing is paid for again (e.g. "translate everything", or a webhook delivered twice).
    $translator->sent = [];
    $run();
    expect($translator->sent)->toBe([]);

    // A new description and a correction in German: only the description, and not into German.
    $company->refresh();
    $company->writeTranslations('en', ['description' => 'A new description']);
    $company->writeTranslations('de', ['description' => 'Selbst übersetzt']);
    $company->save();
    $translator->sent = [];
    $run();
    expect($translator->sent)->toHaveCount(10)
        ->and(collect($translator->sent)->every(fn ($s) => str_ends_with($s, 'A new description')))->toBeTrue()
        ->and($company->fresh()->getTranslation('description', 'de'))->toBe('Selbst übersetzt');

    // Clearing the correction hands German back to machine translation.
    $company->refresh();
    $company->writeTranslations('de', ['description' => '']);
    $company->save();
    $translator->sent = [];
    $run();
    expect($translator->sent)->toBe(['de:A new description']);
});

it('translates the other languages when the service refuses one', function () {
    $company = Company::factory()->published()->create(); // written in English
    $translator = new class implements Translator
    {
        public function translate(array $texts, string $from, string $to): ?array
        {
            if ($to === 'fil') {
                throw new UnsupportedLanguage('target_lang not supported');
            }

            return array_map(fn ($text) => '['.strtoupper($to).'] '.$text, $texts);
        }

        public function translateDetecting(string $text, string $to): ?array
        {
            return null; // not used for company texts
        }
    };

    (new TranslateFields($company, ['tagline']))->handle($translator);

    $company->refresh();
    expect($company->getTranslation('tagline', 'ja', false))->toStartWith('[JA] ')
        ->and($company->getTranslation('tagline', 'fil', false))->toBe('')
        // Visitors reading Filipino see the original instead.
        ->and($company->localized('tagline', 'fil'))->toBe($company->getTranslation('tagline', 'en'));
});

it('drops a queued translation quietly when the company was deleted meanwhile', function () {
    config(['queue.default' => 'database']);
    $company = Company::factory()->published()->create();
    TranslateFields::dispatch($company, ['description']);
    $company->delete();

    $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true])->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

it('queues work only once the database change it belongs to is committed', function () {
    config(['queue.default' => 'database']);
    $company = Company::factory()->published()->create();

    try {
        DB::transaction(function () use ($company) {
            TranslateFields::dispatch($company, ['description']);
            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }
    expect(DB::table('jobs')->count())->toBe(0);

    DB::transaction(fn () => TranslateFields::dispatch($company, ['description']));
    expect(DB::table('jobs')->count())->toBe(1);
});
