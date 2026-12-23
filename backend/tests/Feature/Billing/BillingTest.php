<?php

use App\Enums\CompanyRole;
use App\Enums\TranslationStatus;
use App\Jobs\TranslateFields;
use App\Models\Company;
use App\Models\User;
use App\Notifications\BillingMail;
use App\Plans\Plan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withHeader('Referer', 'http://localhost:3000');
    $this->owner = User::factory()->create(['locale' => 'it']);
});

function stripeEvent(string $type, array $object, array $previous = [], ?string $id = null): array
{
    return ['id' => $id ?? 'evt_'.Str::random(12), 'type' => $type, 'data' => ['object' => $object, 'previous_attributes' => $previous]];
}

function stripeSubscription(Company $company, string $status = 'active', string $price = 'price_pro_month'): array
{
    return [
        'id' => 'sub_123',
        'customer' => $company->stripe_id,
        'status' => $status,
        'metadata' => ['type' => 'default'],
        'cancel_at_period_end' => false,
        'items' => ['data' => [['id' => 'si_1', 'quantity' => 1, 'price' => ['id' => $price, 'product' => 'prod_pro']]]],
    ];
}

it('reads the plan from the subscription', function (string $status, ?string $endsIn, string $plan) {
    $company = Company::factory()->pro($status)->create();
    if ($endsIn !== null) {
        $company->subscriptions()->update(['ends_at' => now()->modify($endsIn)]);
    }

    expect(Plan::for($company->fresh())->key)->toBe($plan);
})->with([
    'active' => ['active', null, 'pro'],
    'past due while Stripe retries' => ['past_due', null, 'pro'],
    'cancelled, paid until the period ends' => ['active', '+5 days', 'pro'],
    'cancelled and ended' => ['canceled', '-1 day', 'free'],
    'checkout not completed' => ['incomplete', null, 'free'],
]);

it('translates edits on Pro and keeps free profiles in their own language', function () {
    Bus::fake([TranslateFields::class]);
    $company = Company::factory()->ownedBy($this->owner)->create([
        'source_locale' => 'en',
        'description' => ['en' => 'Old text', 'de' => 'Alter Text', 'fr' => 'Mon texte corrigé'],
        'translation_status' => ['en' => ['description' => 'original'], 'de' => ['description' => 'machine'], 'fr' => ['description' => 'edited']],
    ]);
    $this->actingAs($this->owner);

    $this->patchJson("/api/v1/manage/companies/{$company->id}", ['locale' => 'en', 'description' => 'New text'])->assertOk();

    Bus::assertNotDispatched(TranslateFields::class);
    $company->refresh();
    // The outdated machine translation is gone (German readers see the English original); the correction stays.
    expect($company->getTranslation('description', 'de', false))->toBe('')
        ->and($company->translationStatus('fr', 'description'))->toBe(TranslationStatus::Edited);

    $this->postJson("/api/v1/manage/companies/{$company->id}/translate")->assertStatus(402)->assertJsonPath('upgrade', true);
    $this->getJson("/api/v1/manage/companies/{$company->id}")
        ->assertJsonPath('data.plan', 'free')
        ->assertJsonPath('data.features.translation', false);

    $pro = Company::factory()->pro()->ownedBy($this->owner)->create(['source_locale' => 'en']);
    $this->patchJson("/api/v1/manage/companies/{$pro->id}", ['locale' => 'en', 'description' => 'New text'])->assertOk();
    Bus::assertDispatched(TranslateFields::class, fn ($job) => $job->model->is($pro));
    $this->postJson("/api/v1/manage/companies/{$pro->id}/translate")->assertStatus(202);
});

it('raises the daily contact-request limit on Pro', function () {
    expect(Plan::named('free')->limit('daily_requests'))->toBe(20)
        ->and(Plan::for(Company::factory()->pro()->create())->limit('daily_requests'))->toBe(100);
});

it('lists the plans publicly', function () {
    $this->getJson('/api/v1/plans')
        ->assertOk()
        ->assertJsonPath('currency', 'eur')
        ->assertJsonPath('data.1.key', 'pro')
        ->assertJsonPath('data.1.prices.month.amount', 2900)
        ->assertJsonPath('data.1.prices.year.amount', 29000)
        ->assertJsonPath('data.1.features.translation', true)
        ->assertJsonMissingPath('data.1.prices.month.stripe_price')
        ->assertJsonPath('available', false);
});

it('shows billing to owners only', function () {
    $company = Company::factory()->pro()->ownedBy($this->owner)->create();
    $admin = User::factory()->create();
    $company->members()->attach($admin, ['role' => CompanyRole::Admin->value]);

    $this->actingAs($admin)->getJson("/api/v1/manage/companies/{$company->id}/billing")->assertForbidden();
    $this->actingAs($admin)->postJson("/api/v1/manage/companies/{$company->id}/checkout", ['interval' => 'month'])->assertForbidden();

    $this->actingAs($this->owner)->getJson("/api/v1/manage/companies/{$company->id}/billing")
        ->assertOk()
        ->assertJsonPath('data.plan', 'pro')
        ->assertJsonPath('data.subscription.interval', 'month')
        ->assertJsonPath('data.subscription.past_due', false)
        ->assertJsonPath('data.invoices', []);
});

it('refuses checkout while billing is not set up, and for companies already on Pro', function () {
    $free = Company::factory()->ownedBy($this->owner)->create();
    $pro = Company::factory()->pro()->ownedBy($this->owner)->create();
    $this->actingAs($this->owner);

    $this->postJson("/api/v1/manage/companies/{$free->id}/checkout", ['interval' => 'month'])->assertStatus(503);

    config(['cashier.secret' => 'sk_test_x']);
    $this->postJson("/api/v1/manage/companies/{$pro->id}/checkout", ['interval' => 'year'])->assertStatus(409);
    $this->postJson("/api/v1/manage/companies/{$free->id}/checkout", ['interval' => 'week'])->assertJsonValidationErrors('interval');
    $this->postJson("/api/v1/manage/companies/{$free->id}/billing-portal")->assertNotFound();
});

it('activates Pro from Stripe\'s webhook: translates everything and tells the owners', function () {
    Notification::fake();
    Bus::fake([TranslateFields::class]);
    $company = Company::factory()->ownedBy($this->owner)->create(['stripe_id' => 'cus_abc']);

    $this->postJson('/stripe/webhook', stripeEvent('customer.subscription.created', stripeSubscription($company)))->assertOk();

    expect(Plan::for($company->fresh())->key)->toBe('pro');
    Notification::assertSentTo($this->owner, BillingMail::class, fn ($n) => $n->kind === BillingMail::ACTIVATED);
    Bus::assertDispatched(TranslateFields::class, fn ($job) => $job->model->is($company));
});

it('acts on an event Stripe delivers twice only once', function () {
    Notification::fake();
    Bus::fake([TranslateFields::class]);
    $company = Company::factory()->ownedBy($this->owner)->create(['stripe_id' => 'cus_abc']);
    $event = stripeEvent('customer.subscription.created', stripeSubscription($company), id: 'evt_once');

    $this->postJson('/stripe/webhook', $event)->assertOk();
    $this->postJson('/stripe/webhook', $event)->assertOk();

    Notification::assertSentToTimes($this->owner, BillingMail::class, 1);
    Bus::assertDispatchedTimes(TranslateFields::class, 1);
});

it('waits for a payment that needed confirmation before activating', function () {
    Notification::fake();
    $company = Company::factory()->ownedBy($this->owner)->create(['stripe_id' => 'cus_abc']);

    $this->postJson('/stripe/webhook', stripeEvent('customer.subscription.created', stripeSubscription($company, 'incomplete')))->assertOk();
    Notification::assertNothingSent();
    expect(Plan::for($company->fresh())->key)->toBe('free');

    $this->postJson('/stripe/webhook', stripeEvent('customer.subscription.updated', stripeSubscription($company), ['status' => 'incomplete']))->assertOk();
    Notification::assertSentTo($this->owner, BillingMail::class, fn ($n) => $n->kind === BillingMail::ACTIVATED);
    expect(Plan::for($company->fresh())->key)->toBe('pro');
});

it('reports failed payments and the end of the subscription', function () {
    Notification::fake();
    $company = Company::factory()->ownedBy($this->owner)->create(['stripe_id' => 'cus_abc']);
    $this->postJson('/stripe/webhook', stripeEvent('customer.subscription.created', stripeSubscription($company, 'past_due')));

    $this->postJson('/stripe/webhook', stripeEvent('invoice.payment_failed', ['id' => 'in_1', 'customer' => 'cus_abc']))->assertOk();
    Notification::assertSentTo($this->owner, BillingMail::class, fn ($n) => $n->kind === BillingMail::PAYMENT_FAILED);
    expect(Plan::for($company->fresh())->key)->toBe('pro');

    $this->postJson('/stripe/webhook', stripeEvent('customer.subscription.deleted', stripeSubscription($company, 'canceled')))->assertOk();
    Notification::assertSentTo($this->owner, BillingMail::class, fn ($n) => $n->kind === BillingMail::ENDED);
    expect(Plan::for($company->fresh())->key)->toBe('free');
});
