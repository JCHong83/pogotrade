<?php

use App\Companies\CompanyRemover;
use App\Enums\CompanyRole;
use App\Enums\ConversationStatus;
use App\Events\ConversationUpdated;
use App\Imports\CompanyImporter;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ConversationMail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
    Event::fake([ConversationUpdated::class]);
    Storage::fake('local');
    $this->withHeader('Referer', 'http://localhost:3000');

    $this->alice = User::factory()->create(['locale' => 'de']);
    $this->acme = Company::factory()->published()->ownedBy($this->alice)->create(['name' => 'Acme', 'claimed_at' => now()]);

    $this->bob = User::factory()->create(['locale' => 'ko']);
    $this->hanbit = Company::factory()->published()->ownedBy($this->bob)->create(['name' => 'Hanbit', 'claimed_at' => now()]);
});

function contactHanbit(array $overrides = []): TestResponse
{
    return test()->postJson('/api/v1/companies/'.test()->hanbit->slug.'/contact', [
        'from_company_id' => test()->acme->id,
        'purpose' => 'buying',
        'subject' => 'Semiconductor parts for our line',
        'message' => 'We are looking for a supplier of packaging parts, about 10,000 units per month.',
        ...$overrides,
    ]);
}

it('sends a contact request that the recipient accepts, then both write', function () {
    $this->actingAs($this->alice);
    $id = contactHanbit()->assertCreated()->json('data.id');

    Notification::assertSentTo($this->bob, ConversationMail::class, fn ($n) => $n->kind === 'request');
    Event::assertDispatched(ConversationUpdated::class);

    // The request's subject names the first room; Alice can't write before it's accepted.
    $room = Conversation::find($id)->rooms()->sole();
    expect($room->title)->toBe('Semiconductor parts for our line');
    $this->postJson("/api/v1/conversations/{$id}/rooms/{$room->id}/messages", ['body' => 'Hello?'])->assertStatus(422);

    $this->actingAs($this->bob);
    $this->getJson("/api/v1/conversations?company={$this->hanbit->id}&box=requests")
        ->assertJsonPath('data.0.id', $id)
        ->assertJsonPath('data.0.company.name', 'Acme')
        ->assertJsonPath('data.0.unread', true);
    $this->getJson('/api/v1/conversations/counts')->assertJsonPath("data.{$this->hanbit->id}.requests", 1);

    $this->getJson("/api/v1/conversations/{$id}")
        ->assertJsonPath('data.can_answer', true)
        ->assertJsonPath('data.can_write', false)
        ->assertJsonPath('data.rooms.0.unread', true);
    $this->getJson("/api/v1/conversations/{$id}/rooms/{$room->id}/messages")
        ->assertJsonPath('data.0.company_id', $this->acme->id);
    $this->postJson("/api/v1/conversations/{$id}/accept")->assertNoContent();
    Notification::assertSentTo($this->alice, ConversationMail::class, fn ($n) => $n->kind === 'accepted');

    $this->postJson("/api/v1/conversations/{$id}/rooms/{$room->id}/messages", ['body' => 'Happy to help. What specs do you need?'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'Happy to help. What specs do you need?');

    $this->getJson('/api/v1/conversations/counts')->assertJsonPath("data.{$this->hanbit->id}.unread", 0); // own message

    $this->actingAs($this->alice);
    $this->getJson('/api/v1/conversations/counts')->assertJsonPath("data.{$this->acme->id}.unread", 1);
    $this->getJson("/api/v1/conversations?company={$this->acme->id}&box=messages")
        ->assertJsonPath('data.0.unread', true)
        ->assertJsonPath('data.0.last_message.excerpt', 'Happy to help. What specs do you need?');
    $this->getJson("/api/v1/conversations/{$id}")->assertJsonPath('data.can_write', true);
    $this->getJson("/api/v1/conversations/{$id}/rooms/{$room->id}/messages")->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/conversations/counts')->assertJsonPath("data.{$this->acme->id}.unread", 0);
});

it('emails once per unread streak, not for every message', function () {
    $conversation = openConversation();
    $url = roomUrl($conversation);
    $this->actingAs($this->bob);

    $this->postJson("{$url}/messages", ['body' => 'First'])->assertCreated();
    $this->postJson("{$url}/messages", ['body' => 'Second'])->assertCreated();

    $messageMails = fn () => Notification::sent($this->alice, ConversationMail::class)->filter(fn ($n) => $n->kind === 'message')->count();
    expect($messageMails())->toBe(1);

    // Once Alice has read the room, the next message emails her again.
    $this->actingAs($this->alice)->getJson("{$url}/messages")->assertOk();
    $this->actingAs($this->bob)->postJson("{$url}/messages", ['body' => 'Third'])->assertCreated();
    expect($messageMails())->toBe(2);
});

it('lets the recipient decline, and keeps the request in the sender\'s sent box', function () {
    $this->actingAs($this->alice);
    $id = contactHanbit()->json('data.id');

    $this->actingAs($this->bob)->postJson("/api/v1/conversations/{$id}/decline")->assertNoContent();
    Notification::assertSentTo($this->alice, ConversationMail::class, fn ($n) => $n->kind === 'declined');

    $this->actingAs($this->alice)
        ->getJson("/api/v1/conversations?company={$this->acme->id}&box=sent")
        ->assertJsonPath('data.0.status', 'declined');
});

it('refuses requests that are not allowed', function () {
    $this->actingAs($this->alice);

    // Unclaimed: no one to answer.
    $imported = (new CompanyImporter('t'))->import([
        'external_id' => '1', 'name' => 'Imported Co', 'country' => 'DE', 'sector' => 'logistics', 'email' => 'info@imported.de',
    ])['company'];
    $this->postJson("/api/v1/companies/{$imported->slug}/contact", [
        'from_company_id' => $this->acme->id, 'purpose' => 'buying', 'subject' => 'Hello', 'message' => str_repeat('a', 30),
    ])->assertJsonValidationErrors('from_company_id');

    // Writing for a company you're not in.
    contactHanbit(['from_company_id' => $this->hanbit->id])->assertJsonValidationErrors('from_company_id');

    // Writing to a company you're also in, as another of your companies.
    $this->hanbit->members()->attach($this->alice, ['role' => 'member']);
    contactHanbit()->assertJsonValidationErrors(['from_company_id' => __('api.contact_own_company')]);
    $this->hanbit->members()->detach($this->alice);

    // A draft profile can't send.
    $this->acme->forceFill(['status' => 'draft'])->save();
    contactHanbit()->assertJsonValidationErrors('from_company_id');
    $this->acme->forceFill(['status' => 'published'])->save();

    // One active thread per pair: the error points to it.
    $id = contactHanbit()->assertCreated()->json('data.id');
    contactHanbit()->assertJsonValidationErrors('from_company_id')->assertJsonPath('errors.conversation_id.0', (string) $id);
});

it('allows one active thread per pair of companies even for requests sent at the same moment', function () {
    $thread = fn (Company $from, Company $to, string $status) => (new Conversation)->forceFill([
        'initiator_company_id' => $from->id, 'recipient_company_id' => $to->id,
        'purpose' => 'buying', 'subject' => 'Parts', 'status' => $status,
    ])->save();

    $thread($this->acme, $this->hanbit, 'declined');
    $thread($this->acme, $this->hanbit, 'pending');
    // Bypassing the contact form's check, as a simultaneous request would.
    expect(fn () => $thread($this->hanbit, $this->acme, 'open'))->toThrow(UniqueConstraintViolationException::class);
});

it('limits new requests per day', function () {
    config(['plans.plans.free.limits.daily_requests' => 1]);
    $this->actingAs($this->alice);
    $other = Company::factory()->published()->create(['claimed_at' => now()]);

    contactHanbit()->assertCreated();
    $this->postJson("/api/v1/companies/{$other->slug}/contact", [
        'from_company_id' => $this->acme->id, 'purpose' => 'other', 'subject' => 'Hello', 'message' => str_repeat('b', 30),
    ])->assertJsonValidationErrors('from_company_id');
});

it('limits new requests per person across all their companies', function () {
    config(['plans.max_daily_requests_per_user' => 1]);
    $this->actingAs($this->alice);
    $second = Company::factory()->published()->ownedBy($this->alice)->create(['claimed_at' => now()]);

    contactHanbit()->assertCreated();
    contactHanbit(['from_company_id' => $second->id])
        ->assertJsonValidationErrors(['from_company_id' => __('api.contact_user_daily_limit')]);
});

it('keeps threads private to the two companies', function () {
    $conversation = openConversation();
    $outsider = User::factory()->create();

    $this->actingAs($outsider)->getJson("/api/v1/conversations/{$conversation->id}")->assertNotFound();
    $this->actingAs($outsider)->postJson("/api/v1/conversations/{$conversation->id}/messages", ['body' => 'x'])->assertNotFound();
    $this->actingAs($outsider)->getJson("/api/v1/conversations?company={$this->hanbit->id}&box=messages")->assertNotFound();
});

it('lets only owners and admins answer requests', function () {
    $this->actingAs($this->alice);
    $id = contactHanbit()->json('data.id');
    $member = User::factory()->create();
    $this->hanbit->members()->attach($member, ['role' => CompanyRole::Member->value]);

    $this->actingAs($member)->getJson("/api/v1/conversations/{$id}")->assertOk()->assertJsonPath('data.can_answer', false);
    $this->actingAs($member)->postJson("/api/v1/conversations/{$id}/accept")->assertForbidden();
});

it('stores attachments privately and serves them to the two companies only', function () {
    $this->actingAs($this->alice);
    $id = contactHanbit(['attachments' => [UploadedFile::fake()->create('specs.pdf', 200, 'application/pdf')]])->assertCreated()->json('data.id');

    $attachment = $this->actingAs($this->bob)->getJson(roomUrl(Conversation::find($id)).'/messages')->json('data.0.attachments.0');
    expect($attachment['name'])->toBe('specs.pdf');

    $this->get("/api/v1/conversations/{$id}/attachments/{$attachment['id']}")->assertOk()->assertDownload('specs.pdf');
    $this->actingAs(User::factory()->create())->get("/api/v1/conversations/{$id}/attachments/{$attachment['id']}")->assertNotFound();

    contactHanbit(['attachments' => [UploadedFile::fake()->create('run.exe', 10)]])->assertJsonValidationErrors('attachments.0');
});

it('deletes attachment files with a deleted company\'s conversations', function () {
    $this->actingAs($this->alice);
    $id = contactHanbit(['attachments' => [UploadedFile::fake()->create('specs.pdf', 200, 'application/pdf')]])->json('data.id');
    expect(Storage::disk('local')->allFiles("conversations/{$id}"))->toHaveCount(1);

    app(CompanyRemover::class)->delete($this->hanbit);

    expect(Storage::disk('local')->exists("conversations/{$id}"))->toBeFalse();
});

it('records reports, and reporting a request declines it', function () {
    $this->actingAs($this->alice);
    $id = contactHanbit()->json('data.id');

    $this->actingAs($this->bob)->postJson("/api/v1/conversations/{$id}/report", ['reason' => 'spam'])->assertCreated();

    expect(Report::sole()->reported_company_id)->toBe($this->acme->id)
        ->and(Conversation::find($id)->status)->toBe(ConversationStatus::Declined);
});

it('shows public contact details for unclaimed profiles, and for claimed ones that choose to', function () {
    $imported = (new CompanyImporter('t'))->import([
        'external_id' => '1', 'name' => 'Imported Co', 'country' => 'DE', 'sector' => 'logistics',
        'email' => 'info@imported.de', 'phone' => '+49 30 123', 'address' => 'Hauptstr. 1',
    ])['company'];

    // Addresses from imports are never shown, not even to Pro members.
    $this->getJson("/api/v1/companies/{$imported->slug}")->assertJsonMissingPath('data.address')
        ->assertJsonPath('data.has_contact_details', true)->assertJsonPath('data.has_pro_contact_details', false);
    $this->getJson("/api/v1/companies/{$imported->slug}/contact-details")
        ->assertJsonPath('data.email', 'info@imported.de')->assertJsonPath('data.address', null)->assertJsonPath('data.locked', false);

    $this->hanbit->update(['email' => 'sales@hanbit.kr', 'show_contact' => false]);
    $this->getJson("/api/v1/companies/{$this->hanbit->slug}")->assertJsonPath('data.has_contact_details', false);
    $this->getJson("/api/v1/companies/{$this->hanbit->slug}/contact-details")->assertNotFound();
});

it('shows the address and contact people only to members of Pro companies', function () {
    $this->hanbit->update([
        'email' => 'sales@hanbit.kr', 'phone' => '+82 2 123', 'show_contact' => true,
        'address' => '12 Teheran-ro', 'city' => 'Seoul',
        'contacts' => [['name' => 'Kim Minji', 'role' => 'Export manager', 'email' => 'minji@hanbit.kr', 'phone' => null]],
    ]);
    $url = "/api/v1/companies/{$this->hanbit->slug}/contact-details";

    $this->getJson("/api/v1/companies/{$this->hanbit->slug}")->assertJsonPath('data.has_pro_contact_details', true);

    // Signed out, and on a free company: email and phone, and a hint that there's more.
    $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.email', 'sales@hanbit.kr')->assertJsonPath('data.address', null)
        ->assertJsonPath('data.contacts', [])->assertJsonPath('data.locked', true);
    $this->actingAs($this->alice)->getJson($url)->assertJsonPath('data.address', null)->assertJsonPath('data.locked', true);

    // A member of a Pro company sees everything.
    app('auth')->forgetGuards(); // the guard keeps the last user between test requests
    $carol = User::factory()->create();
    Company::factory()->pro()->ownedBy($carol)->create();
    $this->actingAs($carol)->getJson($url)
        ->assertJsonPath('data.address', '12 Teheran-ro')->assertJsonPath('data.city', 'Seoul')
        ->assertJsonPath('data.contacts.0.name', 'Kim Minji')->assertJsonPath('data.locked', false);

    // Contact people stay visible to Pro members when email and phone are hidden; the address doesn't.
    $this->hanbit->update(['show_contact' => false]);
    $this->actingAs($carol)->getJson($url)->assertJsonPath('data.email', null)
        ->assertJsonPath('data.address', null)->assertJsonPath('data.contacts.0.email', 'minji@hanbit.kr');
});

it('lets a company list up to five contact people', function () {
    $this->actingAs($this->bob);
    $url = "/api/v1/manage/companies/{$this->hanbit->id}";

    $this->patchJson($url, ['contacts' => [['name' => 'Kim Minji', 'role' => 'CEO', 'email' => 'minji@hanbit.kr']]])
        ->assertOk()->assertJsonPath('data.contacts.0', ['name' => 'Kim Minji', 'role' => 'CEO', 'email' => 'minji@hanbit.kr', 'phone' => null]);

    $this->patchJson($url, ['contacts' => [['name' => 'No Way']]])->assertJsonValidationErrors('contacts.0.email');
    $this->patchJson($url, ['contacts' => array_fill(0, 6, ['name' => 'Kim', 'phone' => '1'])])->assertJsonValidationErrors('contacts');

    $this->patchJson($url, ['contacts' => []])->assertOk()->assertJsonPath('data.contacts', []);
});

/** The API address of a conversation's first room. */
function roomUrl(Conversation $conversation): string
{
    return "/api/v1/conversations/{$conversation->id}/rooms/{$conversation->rooms()->first()->id}";
}

function openConversation(): Conversation
{
    test()->actingAs(test()->alice);
    $id = contactHanbit()->json('data.id');
    test()->actingAs(test()->bob)->postJson("/api/v1/conversations/{$id}/accept");

    return Conversation::find($id);
}
