<?php

use App\Enums\CompanyOrigin;
use App\Enums\ImportRunStatus;
use App\Imports\CompanyImporter;
use App\Models\Company;
use App\Models\ImportRun;
use App\Models\User;

function importRecord(array $overrides = []): array
{
    return [
        'external_id' => 'KR-1001',
        'name' => '(주)한빛전자',
        'country' => 'kr',
        'sector' => 'electronics',
        'website' => 'www.hanbit-elec.co.kr',
        'email' => 'info@hanbit-elec.co.kr',
        'city' => 'Seoul',
        'description' => '반도체 부품을 생산합니다.',
        'source_url' => 'https://example.org/registry/1001',
        ...$overrides,
    ];
}

it('creates a public, unclaimed profile in the country language', function () {
    $outcome = (new CompanyImporter('kr-registry'))->import(importRecord());

    expect($outcome['result'])->toBe('created');
    $company = Company::sole();
    expect($company->origin)->toBe(CompanyOrigin::Imported)
        ->and($company->isPublished())->toBeTrue()
        ->and($company->isClaimed())->toBeFalse()
        ->and($company->slug)->toBe('hanbitjeonja')
        ->and($company->source_locale)->toBe('ko')
        ->and($company->website)->toBe('https://www.hanbit-elec.co.kr')
        ->and($company->website_domain)->toBe('hanbit-elec.co.kr')
        ->and($company->getTranslation('description', 'ko'))->toBe('반도체 부품을 생산합니다.');

    $this->getJson("/api/v1/companies/{$company->slug}")->assertOk()->assertJsonPath('data.claimed', false)
        // The profile names where its data comes from (GDPR Art. 14).
        ->assertJsonPath('data.source', ['name' => 'kr-registry', 'url' => 'https://example.org/registry/1001']);
});

it('updates on re-import, matching by source and id, then by website', function () {
    $importer = new CompanyImporter('kr-registry');
    $importer->import(importRecord());

    expect($importer->import(importRecord())['result'])->toBe('unchanged')
        ->and($importer->import(importRecord(['city' => 'Busan']))['result'])->toBe('updated');

    // Another source describing the same website updates the same profile.
    $other = (new CompanyImporter('kr-chamber'))->import(importRecord(['external_id' => 'X9', 'phone' => '+82 2 1234']));
    expect($other['result'])->toBe('updated')
        ->and(Company::count())->toBe(1)
        ->and(Company::sole()->phone)->toBe('+82 2 1234');
});

it('keeps a group\'s companies apart when they share a website', function () {
    (new CompanyImporter('wikidata'))->import(importRecord(['external_id' => 'Q1', 'country' => 'SE', 'website' => 'https://www.group.com']));

    // The group's company in another country is not the same company.
    $importer = new CompanyImporter('prh');
    $importer->import(importRecord(['external_id' => 'FI-1', 'country' => 'FI', 'website' => 'https://www.group.com']));
    // Nor is a second company from the same source with the same website.
    $importer->import(importRecord(['external_id' => 'FI-2', 'name' => 'Group Services Oy', 'country' => 'FI', 'website' => 'https://www.group.com']));

    expect(Company::count())->toBe(3)
        ->and(Company::where('import_ref', 'Q1')->sole()->country)->toBe('SE');
});

it('does not match companies by shared hosting domains', function () {
    $importer = new CompanyImporter('kr-registry');
    $importer->import(importRecord(['external_id' => 'A', 'website' => 'https://blog.naver.com/a']));
    $importer->import(importRecord(['external_id' => 'B', 'name' => 'Other', 'website' => 'https://blog.naver.com/b']));

    expect(Company::count())->toBe(2);
});

it('never changes a claimed company', function () {
    $importer = new CompanyImporter('kr-registry');
    $company = $importer->import(importRecord())['company'];
    $company->forceFill(['claimed_at' => now()])->save();

    expect($importer->import(importRecord(['city' => 'Busan']))['result'])->toBe('skipped_claimed')
        ->and($company->refresh()->city)->toBe('Seoul');
});

it('reports invalid records', function () {
    $outcome = (new CompanyImporter('kr-registry'))->import(importRecord(['sector' => 'nope', 'name' => '']));

    expect($outcome['result'])->toBe('invalid')
        ->and($outcome['errors'])->toHaveKeys(['sector', 'name']);
});

it('imports a JSON Lines file from the command line', function () {
    $path = tempnam(sys_get_temp_dir(), 'import');
    file_put_contents($path, implode("\n", [
        json_encode(importRecord(), JSON_UNESCAPED_UNICODE),
        json_encode(importRecord(['external_id' => 'DE-1', 'name' => 'Müller GmbH', 'country' => 'DE', 'website' => 'mueller.de', 'description' => 'Maschinenbau.']), JSON_UNESCAPED_UNICODE),
        '{"broken"',
        '',
    ]));

    $this->artisan('companies:import', ['file' => $path, '--source' => 'test', '--dry-run' => true])->assertSuccessful();
    expect(Company::count())->toBe(0);

    $this->artisan('companies:import', ['file' => $path, '--source' => 'test'])->assertSuccessful();
    expect(Company::count())->toBe(2)
        ->and(Company::where('slug', 'muller-gmbh')->value('source_locale'))->toBe('de')
        ->and(file_get_contents("{$path}.errors.jsonl"))->toContain('"line":3');

    // Both runs are recorded for the admin dashboard.
    [$dry, $real] = ImportRun::orderBy('id')->get();
    expect($dry->dry_run)->toBeTrue()
        ->and($real->status)->toBe(ImportRunStatus::Completed)
        ->and($real->counts)->toMatchArray(['created' => 2, 'invalid' => 1])
        ->and($real->errors[0]['line'])->toBe(3)
        ->and($real->error_file)->toBe("{$path}.errors.jsonl");

    @unlink($path);
    @unlink("{$path}.errors.jsonl");
});

it('points to the existing listing instead of creating a duplicate', function () {
    (new CompanyImporter('kr-registry'))->import(importRecord());
    $user = User::factory()->create();

    $this->withHeader('Referer', 'http://localhost:3000')->actingAs($user)
        ->postJson('/api/v1/manage/companies', [
            'name' => 'Hanbit Electronics', 'country' => 'KR', 'sector' => 'electronics',
            'source_locale' => 'en', 'website' => 'https://hanbit-elec.co.kr',
        ])
        ->assertStatus(409)
        ->assertJsonPath('claim_slug', 'hanbitjeonja');
});

it('keeps business mailboxes and leaves out addresses that name a person', function () {
    foreach (['info@x.kr', 'sales.eu@x.de', 'Export2@x.it', 'kontakt+web@x.pl', 'vertrieb-de@x.de'] as $email) {
        expect(CompanyImporter::isRoleAddress($email))->toBeTrue("{$email} is a business mailbox");
    }
    foreach (['jan.kowalski@x.pl', 'hans@x.de', 'kim.minsu@x.kr', 'm.rossi@x.it'] as $email) {
        expect(CompanyImporter::isRoleAddress($email))->toBeFalse("{$email} names a person");
    }

    $company = (new CompanyImporter('kr-registry'))->import(importRecord(['email' => 'kim.minsu@hanbit-elec.co.kr']))['company'];
    expect($company->email)->toBeNull();

    // A source assessed as a public register of business contacts may keep them.
    config(['imports.sources.kr-registry' => ['name' => 'KR registry', 'personal_emails' => true]]);
    $company = (new CompanyImporter('kr-registry'))->import(importRecord(['email' => 'kim.minsu@hanbit-elec.co.kr']))['company'];
    expect($company->email)->toBe('kim.minsu@hanbit-elec.co.kr');
    $this->getJson("/api/v1/companies/{$company->slug}")->assertJsonPath('data.source.name', 'KR registry');

    // Once its team takes over the profile, the source is no longer shown.
    $company->forceFill(['claimed_at' => now()])->save();
    $this->getJson("/api/v1/companies/{$company->slug}")->assertJsonPath('data.source', null);
});
