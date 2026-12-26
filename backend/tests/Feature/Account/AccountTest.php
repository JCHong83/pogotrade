<?php

use App\Companies\CompanyRemover;
use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    $this->withHeader('Referer', 'http://localhost:3000');
    $this->user = User::factory()->create(['name' => 'Alice', 'email' => 'alice@acme.example']);
});

it('exports the user\'s own data as a download', function () {
    $company = Company::factory()->published()->ownedBy($this->user)->create(['name' => 'Acme', 'claimed_at' => now()]);
    $other = Company::factory()->published()->create();
    $conversation = new Conversation;
    $conversation->forceFill(['initiator_company_id' => $company->id, 'recipient_company_id' => $other->id, 'initiator_user_id' => $this->user->id, 'purpose' => 'buying', 'subject' => 'Parts', 'status' => 'open'])->save();
    $room = $conversation->rooms()->create(['title' => 'Parts']);
    $conversation->messages()->forceCreate(['chat_room_id' => $room->id, 'company_id' => $company->id, 'user_id' => $this->user->id, 'body' => 'Hello from Alice']);

    $response = $this->actingAs($this->user)->get('/api/v1/user/export')->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('attachment; filename="sogdan-data-')
        ->and($response->json('account.email'))->toBe('alice@acme.example')
        ->and($response->json('companies.0'))->toMatchArray(['name' => 'Acme', 'role' => 'owner'])
        ->and($response->json('messages_written.0.body'))->toBe('Hello from Alice')
        ->and($response->json('contact_requests_started.0'))->toMatchArray(['from_company' => 'Acme', 'subject' => 'Parts'])
        ->and($response->json('about'))->toHaveKeys(['purposes', 'recipients', 'retention', 'source', 'rights', 'privacy_policy'])
        ->and($response->json())->toHaveKeys(['invitations_sent', 'removal_requests', 'sessions']);
});

it('deletes the account with its own company, and releases imported listings', function () {
    $registered = Company::factory()->published()->ownedBy($this->user)->create(['claimed_at' => now()]);
    $imported = Company::factory()->published()->ownedBy($this->user)->create(['origin' => 'imported', 'claimed_at' => now(), 'verified_at' => now()]);
    $shared = Company::factory()->published()->ownedBy($this->user)->create(['claimed_at' => now()]);
    $shared->members()->attach(User::factory()->create(), ['role' => CompanyRole::Owner->value]);

    $this->actingAs($this->user)->getJson('/api/v1/user/deletion')
        ->assertJsonPath('data.blocking', [])
        ->assertJsonPath('data.deleted.0.id', $registered->id)
        ->assertJsonPath('data.released.0.id', $imported->id);

    Password::createToken($this->user); // a reset link they asked for

    $this->deleteJson('/api/v1/user', ['password' => 'wrong'])->assertJsonValidationErrors('password');
    $this->deleteJson('/api/v1/user', ['password' => 'password'])->assertNoContent();

    expect(User::find($this->user->id))->toBeNull()
        ->and(Company::find($registered->id))->toBeNull()
        ->and($imported->fresh()->isClaimed())->toBeFalse()
        ->and($imported->fresh()->verified_at)->toBeNull()
        ->and($shared->fresh()->members()->count())->toBe(1)
        ->and(DB::table('password_reset_tokens')->where('email', $this->user->email)->exists())->toBeFalse();
});

it('cancels the Pro subscription of a released listing and forgets its Stripe customer', function () {
    $imported = Company::factory()->published()->ownedBy($this->user)->create([
        'origin' => 'imported', 'claimed_at' => now(), 'stripe_id' => 'cus_123', 'pm_type' => 'visa', 'pm_last_four' => '4242',
    ]);
    $remover = $this->mock(CompanyRemover::class);
    $remover->shouldReceive('cancelSubscription')->once()->withArgs(fn (Company $c) => $c->is($imported));
    $remover->shouldNotReceive('delete');

    $this->actingAs($this->user)->deleteJson('/api/v1/user', ['password' => 'password'])->assertNoContent();

    $imported->refresh();
    expect($imported->isClaimed())->toBeFalse()
        ->and($imported->stripe_id)->toBeNull()
        ->and($imported->pm_last_four)->toBeNull();
});

it('refuses while the user is the only owner of a team', function () {
    $company = Company::factory()->published()->ownedBy($this->user)->create(['claimed_at' => now()]);
    $company->members()->attach(User::factory()->create(), ['role' => CompanyRole::Member->value]);

    $this->actingAs($this->user)->getJson('/api/v1/user/deletion')->assertJsonPath('data.blocking.0.id', $company->id);
    $this->deleteJson('/api/v1/user', ['password' => 'password'])->assertStatus(409);
    expect(User::find($this->user->id))->not->toBeNull();
});
