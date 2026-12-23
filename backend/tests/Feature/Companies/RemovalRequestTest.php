<?php

use App\Enums\RemovalStatus;
use App\Filament\Resources\RemovalRequests\Pages\ListRemovalRequests;
use App\Imports\CompanyImporter;
use App\Models\Company;
use App\Models\RemovalRequest;
use App\Models\User;
use App\Notifications\RemovalDecided;
use App\Notifications\RemovalReceived;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    $this->withHeader('Referer', 'http://localhost:3000');
});

/** Opens the link in the confirmation email, as the website's confirm-removal page does. */
function confirmRemovalPath(RemovalRequest $request): string
{
    parse_str((string) parse_url(RemovalReceived::confirmationUrl($request), PHP_URL_QUERY), $q);

    return "/api/v1/removal-requests/{$q['id']}/confirm?expires={$q['expires']}&signature={$q['signature']}";
}

function removalRecord(): array
{
    return ['external_id' => 'DE-7', 'name' => 'Klein GmbH', 'country' => 'DE', 'sector' => 'logistics', 'website' => 'klein-logistik.de', 'description' => 'Spedition.'];
}

it('takes down an imported listing on request and keeps it from coming back', function () {
    $company = (new CompanyImporter('de-registry'))->import(removalRecord())['company'];

    $this->withHeader('Accept-Language', 'de')->postJson("/api/v1/companies/{$company->slug}/removal-request", [
        'name' => 'Hans Klein', 'email' => 'hans@klein-logistik.de', 'relationship' => 'owner',
        'reason' => 'Please remove our company, we do not want to be listed.',
    ])->assertCreated();

    $request = RemovalRequest::sole();
    expect($request->locale)->toBe('de')
        ->and($request->status)->toBe(RemovalStatus::Unconfirmed);
    Notification::assertSentTo($request, RemovalReceived::class);

    // Not in the queue until the requester opens the link sent to their address.
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    Livewire::test(ListRemovalRequests::class)->assertCanNotSeeTableRecords([$request]);
    auth()->logout();
    $this->getJson(confirmRemovalPath($request))->assertOk();
    expect($request->fresh()->status)->toBe(RemovalStatus::Pending);

    $this->actingAs($admin);
    Livewire::test(ListRemovalRequests::class)->assertCanSeeTableRecords([$request])->callTableAction('remove', $request);

    expect(Company::find($company->id))->toBeNull()
        ->and($request->fresh()->status)->toBe(RemovalStatus::Removed)
        ->and($request->fresh()->company_name)->toBe('Klein GmbH');
    Notification::assertSentTo($request, RemovalDecided::class);

    // The next import skips it, even under another id with the same website.
    expect((new CompanyImporter('de-registry'))->import(removalRecord())['result'])->toBe('suppressed')
        ->and((new CompanyImporter('other'))->import([...removalRecord(), 'external_id' => 'X'])['result'])->toBe('suppressed')
        ->and(Company::count())->toBe(0);
});

it('only takes requests for unclaimed listings', function () {
    $claimed = Company::factory()->published()->ownedBy(User::factory()->create())->create(['claimed_at' => now()]);

    $this->postJson("/api/v1/companies/{$claimed->slug}/removal-request", [
        'name' => 'X', 'email' => 'x@example.com', 'relationship' => 'other', 'reason' => 'Remove this please.',
    ])->assertStatus(422);
    expect(RemovalRequest::count())->toBe(0);
});

it('keeps a listing claimed after the request, and does not tell the requester it was removed', function () {
    $company = (new CompanyImporter('de-registry'))->import(removalRecord())['company'];
    $this->postJson("/api/v1/companies/{$company->slug}/removal-request", [
        'name' => 'Hans Klein', 'email' => 'hans@example.com', 'relationship' => 'other', 'reason' => 'Please remove this company listing.',
    ])->assertCreated();
    $request = RemovalRequest::sole();
    $this->getJson(confirmRemovalPath($request))->assertOk();
    $company->forceFill(['claimed_at' => now()])->save();

    $this->actingAs(User::factory()->admin()->create());
    Livewire::test(ListRemovalRequests::class)->callTableAction('remove', $request)->assertNotified('Claimed since the request: kept');

    expect(Company::find($company->id))->not->toBeNull()
        ->and($request->fresh()->status)->toBe(RemovalStatus::Pending);
    Notification::assertNotSentTo($request, RemovalDecided::class);
});

it('only confirms with an intact, recent link', function () {
    $company = (new CompanyImporter('de-registry'))->import(removalRecord())['company'];
    $this->postJson("/api/v1/companies/{$company->slug}/removal-request", [
        'name' => 'Someone', 'email' => 'victim@example.com', 'relationship' => 'other', 'reason' => 'Please remove this company listing.',
    ])->assertCreated();
    $request = RemovalRequest::sole();
    $path = confirmRemovalPath($request);

    $this->getJson(preg_replace('/signature=./', 'signature=x', $path))->assertForbidden();
    $this->travel(8)->days();
    $this->getJson($path)->assertForbidden();
    expect($request->fresh()->status)->toBe(RemovalStatus::Unconfirmed);

    // Never confirmed: deleted with the requester's details.
    $this->travel(7)->days();
    $this->artisan('privacy:prune')->assertSuccessful();
    expect(RemovalRequest::count())->toBe(0);
});
