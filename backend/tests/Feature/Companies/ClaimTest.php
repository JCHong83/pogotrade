<?php

use App\Account\AccountService;
use App\Claims\ClaimService;
use App\Enums\ClaimMethod;
use App\Enums\ClaimStatus;
use App\Filament\Resources\CompanyClaims\Pages\ListCompanyClaims;
use App\Imports\CompanyImporter;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\User;
use App\Notifications\ClaimDecided;
use App\Notifications\ClaimEmailVerification;
use App\Privacy\Retention;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** @param  array<string, string>  $overrides */
function claimant(array $overrides = []): array
{
    return [
        'first_name' => 'Jane',
        'last_name' => 'Müller',
        'message' => 'I am the managing director of Acme Robotics.',
        ...$overrides,
    ];
}

/** The path and query of the link in the email, as the website calls the API with them. */
function claimEmailLink(CompanyClaim $claim): string
{
    parse_str((string) parse_url(ClaimEmailVerification::confirmationUrl($claim), PHP_URL_QUERY), $q);

    return "/api/v1/claim-emails/{$q['id']}/confirm?".http_build_query(['expires' => $q['expires'], 'hash' => $q['hash'], 'signature' => $q['signature']]);
}

beforeEach(function () {
    Notification::fake();
    $this->withHeader('Referer', 'http://localhost:3000');
    $this->company = (new CompanyImporter('test'))->import([
        'external_id' => '1', 'name' => 'Acme Robotics', 'country' => 'DE', 'sector' => 'industrial_machinery',
        'website' => 'https://www.acme-robotics.de', 'description' => 'Roboter.',
    ])['company'];
});

it('finds unclaimed companies by name or website', function () {
    $this->actingAs(User::factory()->create());

    $this->getJson('/api/v1/claims/search?q=acme')->assertOk()->assertJsonPath('data.0.slug', 'acme-robotics');
    $this->getJson('/api/v1/claims/search?q=https://acme-robotics.de/about')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/claims/search?q=100%')->assertOk()->assertJsonCount(0, 'data');
});

it('hands the profile over at once to someone with an email on the company domain', function () {
    $user = User::factory()->create(['email' => 'jane@sales.acme-robotics.de']);
    $this->actingAs($user);

    $this->getJson('/api/v1/claims/acme-robotics')->assertOk()->assertJsonPath('data.instant', true);
    $this->postJson('/api/v1/claims/acme-robotics')
        ->assertCreated()
        ->assertJsonPath('data.company_id', $this->company->id);

    expect($this->company->refresh()->isClaimed())->toBeTrue()
        ->and($this->company->roleOf($user)?->value)->toBe('owner');

    $this->getJson("/api/v1/manage/companies/{$this->company->id}")->assertOk();
    $this->getJson('/api/v1/companies/acme-robotics')->assertJsonPath('data.claimed', true);
});

it('sends anyone else to review, and the team decides', function () {
    $user = User::factory()->create(['email' => 'jane@gmail.com']);
    $this->actingAs($user);

    $this->getJson('/api/v1/claims/acme-robotics')->assertJsonPath('data.instant', false);
    $this->postJson('/api/v1/claims/acme-robotics', ['message' => 'too short'])
        ->assertJsonValidationErrors(['message', 'first_name', 'last_name']);
    $this->postJson('/api/v1/claims/acme-robotics', [...claimant(), 'company_email' => 'not an email'])
        ->assertJsonValidationErrors('company_email');
    $this->postJson('/api/v1/claims/acme-robotics', claimant())->assertStatus(202);
    $this->postJson('/api/v1/claims/acme-robotics', claimant())->assertJsonValidationErrors('company');

    expect($this->company->refresh()->isClaimed())->toBeFalse();

    $claim = CompanyClaim::sole();
    $this->artisan('claims:review', ['claim' => $claim->id, '--approve' => true])->assertSuccessful();

    expect($this->company->refresh()->isClaimed())->toBeTrue()
        ->and($claim->refresh()->status)->toBe(ClaimStatus::Approved);
    Notification::assertSentTo($user, ClaimDecided::class);
});

it('declines the other requests once a company is claimed', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    $claims = app(ClaimService::class);

    $a = $claims->requestReview($first, $this->company, claimant(['message' => 'I work at Acme Robotics as CEO.']));
    $b = $claims->requestReview($second, $this->company, claimant(['message' => 'I work at Acme Robotics as COO.']));
    $claims->approve($a);

    expect($b->refresh()->status)->toBe(ClaimStatus::Rejected);
    Notification::assertSentTo($second, ClaimDecided::class);

    $this->actingAs(User::factory()->create(['email' => 'x@acme-robotics.de']))
        ->postJson('/api/v1/claims/acme-robotics')->assertJsonValidationErrors('company');
});

it('requires a verified email', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->getJson('/api/v1/claims/acme-robotics')->assertForbidden();
});

it('only offers published companies', function () {
    Company::query()->update(['status' => 'draft']);
    $this->actingAs(User::factory()->create())->getJson('/api/v1/claims/acme-robotics')->assertNotFound();
});

it('keeps the claimant details and the optional company email', function () {
    $this->actingAs(User::factory()->create(['email' => 'jane@gmail.com']));

    $this->postJson('/api/v1/claims/acme-robotics', [...claimant(), 'company_email' => 'jane@acme-robotics.de'])->assertStatus(202);

    $claim = CompanyClaim::sole();
    expect($claim->method)->toBe(ClaimMethod::Review)
        ->and($claim->claimantName())->toBe('Jane Müller')
        ->and($claim->company_email)->toBe('jane@acme-robotics.de');
});

it('approves the claim once the link sent to the company email is opened', function () {
    $user = User::factory()->create(['email' => 'jane@gmail.com', 'locale' => 'de']);
    $claim = app(ClaimService::class)->requestReview($user, $this->company, claimant(['company_email' => 'jane@acme-robotics.de']));

    // Nothing to open before the team sends it.
    $this->getJson(claimEmailLink($claim))->assertJsonValidationErrors('claim');

    app(ClaimService::class)->sendCompanyEmailVerification($claim);
    Notification::assertSentTo(
        new AnonymousNotifiable,
        ClaimEmailVerification::class,
        fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'jane@acme-robotics.de' && $n->locale === 'de',
    );

    $link = claimEmailLink($claim->refresh());
    expect(ClaimEmailVerification::confirmationUrl($claim))->toStartWith('http://localhost:3000/de/confirm-claim-email?');

    // Signed: tampering with it fails; no account needed to open it.
    $this->getJson(str_replace('hash=', 'hash=0', $link))->assertForbidden();
    $this->getJson($link)->assertOk();
    $this->getJson($link)->assertOk(); // opening it again is harmless

    expect($claim->refresh()->status)->toBe(ClaimStatus::Approved)
        ->and($claim->company_email_verified_at)->not->toBeNull()
        ->and($this->company->refresh()->roleOf($user)?->value)->toBe('owner');
    Notification::assertSentTo($user, ClaimDecided::class);
});

it('stops a company email link once the claim was decided otherwise', function () {
    $claims = app(ClaimService::class);
    $claim = $claims->requestReview(User::factory()->create(), $this->company, claimant(['company_email' => 'x@acme-robotics.de']));
    $claims->sendCompanyEmailVerification($claim);
    $claims->reject($claim);

    $this->getJson(claimEmailLink($claim))->assertJsonValidationErrors('claim');
    expect($this->company->refresh()->isClaimed())->toBeFalse();
});

it('takes claims with a registry extract and an identity document', function () {
    Storage::fake('local');
    $user = User::factory()->create(['email' => 'jane@gmail.com']);
    $this->actingAs($user);

    $this->post('/api/v1/claims/acme-robotics/documents', [...claimant()], ['Accept' => 'application/json'])
        ->assertJsonValidationErrors(['vat_number', 'registration_number', 'registration_document', 'id_document']);
    $this->post('/api/v1/claims/acme-robotics/documents', [
        ...claimant(), 'vat_number' => 'DE123456789', 'registration_number' => 'HRB 12345',
        'registration_document' => UploadedFile::fake()->create('extract.exe', 10),
        'id_document' => UploadedFile::fake()->image('id.jpg'),
    ], ['Accept' => 'application/json'])->assertJsonValidationErrors('registration_document');

    $this->post('/api/v1/claims/acme-robotics/documents', [
        ...claimant(), 'vat_number' => 'DE123456789', 'registration_number' => 'HRB 12345',
        'registration_document' => UploadedFile::fake()->create('extract.pdf', 200, 'application/pdf'),
        'id_document' => UploadedFile::fake()->image('id.jpg'),
    ], ['Accept' => 'application/json'])->assertStatus(202);

    $claim = CompanyClaim::sole();
    expect($claim->method)->toBe(ClaimMethod::Documents)
        ->and($claim->vat_number)->toBe('DE123456789')
        ->and($claim->registration_number)->toBe('HRB 12345');
    Storage::disk('local')->assertExists([$claim->registration_document, $claim->id_document]);

    $this->getJson('/api/v1/claims/acme-robotics')->assertJsonPath('data.pending', true);
});

it('deletes claim documents a while after the decision, and the details later', function () {
    Storage::fake('local');
    $claims = app(ClaimService::class);
    $claim = $claims->requestWithDocuments(User::factory()->create(), $this->company, [
        ...claimant(), 'vat_number' => 'DE123456789', 'registration_number' => 'HRB 12345',
    ], UploadedFile::fake()->create('extract.pdf', 10), UploadedFile::fake()->image('id.png'));
    $files = [$claim->registration_document, $claim->id_document];
    $claims->reject($claim);

    $this->travel(31)->days();
    app(Retention::class)->prune();
    Storage::disk('local')->assertMissing($files);
    expect($claim->refresh()->hasDocuments())->toBeFalse()->and($claim->vat_number)->toBe('DE123456789');

    $this->travel(12)->months();
    app(Retention::class)->prune();
    expect($claim->refresh()->first_name)->toBeNull()->and($claim->vat_number)->toBeNull();
});

it('deletes claim documents with the account', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $claim = app(ClaimService::class)->requestWithDocuments($user, $this->company, [
        ...claimant(), 'vat_number' => 'DE123456789', 'registration_number' => 'HRB 12345',
    ], UploadedFile::fake()->create('extract.pdf', 10), UploadedFile::fake()->image('id.png'));

    app(AccountService::class)->delete($user);

    Storage::disk('local')->assertMissing($claim->id_document);
});

it('lets the team send the verification email from the admin panel', function () {
    $admin = User::factory()->admin()->create();
    $claim = app(ClaimService::class)->requestReview(User::factory()->create(), $this->company, claimant(['company_email' => 'jane@acme-robotics.de']));

    $this->actingAs($admin);
    Livewire::test(ListCompanyClaims::class)
        ->callTableAction('sendCompanyEmail', $claim)
        ->assertHasNoTableActionErrors();

    expect($claim->refresh()->company_email_sent_at)->not->toBeNull();
    Notification::assertSentTo(new AnonymousNotifiable, ClaimEmailVerification::class);
});
