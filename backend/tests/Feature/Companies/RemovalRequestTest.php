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
    expect($request->locale)->toBe('de');
    Notification::assertSentTo($request, RemovalReceived::class);

    $this->actingAs(User::factory()->admin()->create());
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
    $company->forceFill(['claimed_at' => now()])->save();

    $this->actingAs(User::factory()->admin()->create());
    Livewire::test(ListRemovalRequests::class)->callTableAction('remove', $request)->assertNotified('Claimed since the request: kept');

    expect(Company::find($company->id))->not->toBeNull()
        ->and($request->fresh()->status)->toBe(RemovalStatus::Pending);
    Notification::assertNotSentTo($request, RemovalDecided::class);
});
