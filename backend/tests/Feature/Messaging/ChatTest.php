<?php

use App\Events\ChatMessageSent;
use App\Events\ChatMessageTranslated;
use App\Events\ChatRoomUpdated;
use App\Events\ConversationUpdated;
use App\Messaging\ChatTranslation;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\MessageTranslation;
use App\Models\User;
use App\Plans\Plan;
use App\Translation\Translator;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->withHeader('Referer', 'http://localhost:3000');

    $this->alice = User::factory()->create(['locale' => 'de']);
    $this->bob = User::factory()->create(['locale' => 'ko']);
});

/** An accepted conversation between Alice's and Bob's companies, Pro or not. */
function chat(bool $acmePro = false, bool $hanbitPro = false): Conversation
{
    $acme = ($acmePro ? Company::factory()->pro() : Company::factory())->published()->ownedBy(test()->alice)->create(['claimed_at' => now()]);
    $hanbit = ($hanbitPro ? Company::factory()->pro() : Company::factory())->published()->ownedBy(test()->bob)->create(['claimed_at' => now()]);

    test()->actingAs(test()->alice)->postJson("/api/v1/companies/{$hanbit->slug}/contact", [
        'from_company_id' => $acme->id, 'purpose' => 'buying', 'subject' => 'Packaging parts',
        'message' => 'We are looking for a supplier of packaging parts, about 10,000 units per month.',
    ])->assertCreated();
    $conversation = Conversation::latest('id')->firstOrFail();
    test()->actingAs(test()->bob)->postJson("/api/v1/conversations/{$conversation->id}/accept")->assertNoContent();

    return $conversation;
}

it('opens and renames titled rooms, each with its own messages and read state', function () {
    Event::fake([ChatMessageSent::class, ChatRoomUpdated::class, ConversationUpdated::class]);
    $c = chat();
    $base = "/api/v1/conversations/{$c->id}/rooms";

    $this->actingAs($this->bob);
    $this->postJson($base, ['title' => ''])->assertJsonValidationErrors('title');
    $samples = $this->postJson($base, ['title' => 'Samples'])->assertCreated()->json('data.id');
    Event::assertDispatched(ChatRoomUpdated::class);

    $this->postJson("{$base}/{$samples}/messages", ['body' => 'Sending 5 samples on Monday.'])
        ->assertCreated()
        ->assertJsonPath('data.room_id', $samples);
    Event::assertDispatched(ChatMessageSent::class, fn ($e) => $e->message->chat_room_id === $samples
        && $e->broadcastWith()['message']['body'] === 'Sending 5 samples on Monday.');

    $this->actingAs($this->alice);
    $rooms = collect($this->getJson("/api/v1/conversations/{$c->id}")->json('data.rooms'))->keyBy('title');
    expect($rooms['Samples']['unread'])->toBeTrue()
        ->and($rooms['Packaging parts']['unread'])->toBeFalse() // her own request
        ->and($rooms['Samples']['last_message']['excerpt'])->toBe('Sending 5 samples on Monday.');

    $this->postJson("{$base}/{$samples}/read")->assertNoContent();
    $this->getJson('/api/v1/conversations/counts')->assertJsonPath("data.{$c->initiator_company_id}.unread", 0);

    $this->patchJson("{$base}/{$samples}", ['title' => 'Samples batch 1'])->assertNoContent();
    expect($c->rooms()->find($samples)->title)->toBe('Samples batch 1');
});

it('pages through older messages', function () {
    Event::fake([ChatMessageSent::class, ConversationUpdated::class]);
    config(['messaging.page_size' => 3]);
    $c = chat();
    $url = "/api/v1/conversations/{$c->id}/rooms/{$c->rooms()->first()->id}/messages";
    $this->actingAs($this->bob);
    foreach (range(1, 4) as $i) {
        $this->postJson($url, ['body' => "Message {$i}"])->assertCreated();
    }

    $latest = $this->getJson($url)->assertJsonCount(3, 'data')->assertJsonPath('meta.has_older', true);
    expect($latest->json('data.2.body'))->toBe('Message 4');

    $older = $this->getJson("{$url}?before={$latest->json('data.0.id')}")->assertJsonPath('meta.has_older', false);
    expect(collect($older->json('data'))->pluck('body')->all())->toBe([
        'We are looking for a supplier of packaging parts, about 10,000 units per month.', 'Message 1',
    ]);
});

it('keeps rooms closed to others and to requests that are not accepted', function () {
    $c = chat();
    $room = $c->rooms()->first();

    $this->actingAs(User::factory()->create())
        ->getJson("/api/v1/conversations/{$c->id}/rooms/{$room->id}/messages")->assertNotFound();

    $c->forceFill(['status' => 'declined'])->save();
    $this->actingAs($this->bob)->postJson("/api/v1/conversations/{$c->id}/rooms", ['title' => 'New'])->assertStatus(422);

    // A room id from another conversation doesn't work here.
    $other = chat();
    $this->getJson("/api/v1/conversations/{$other->id}/rooms/{$room->id}/messages")->assertNotFound();
});

it('limits the rooms of one conversation', function () {
    config(['messaging.max_rooms' => 2]);
    $c = chat();
    $this->actingAs($this->bob)->postJson("/api/v1/conversations/{$c->id}/rooms", ['title' => 'Second'])->assertCreated();
    $this->postJson("/api/v1/conversations/{$c->id}/rooms", ['title' => 'Third'])->assertJsonValidationErrors('title');
});

it('authorizes the live channel for the two companies only', function () {
    $c = chat();
    $channel = Broadcast::getChannels()['conversation.{conversationId}'];

    expect($channel($this->alice, $c->id))->toBeTrue()
        ->and($channel($this->bob, $c->id))->toBeTrue()
        ->and($channel(User::factory()->create(), $c->id))->toBeFalse();
});

it('offers the translator only when both companies are on Pro', function () {
    $c = chat(acmePro: true, hanbitPro: false);
    $room = $c->rooms()->first();

    $this->actingAs($this->alice)->getJson("/api/v1/conversations/{$c->id}")
        ->assertJsonPath('data.translation.available', false)
        ->assertJsonPath('data.translation.own_plan', true);
    $this->patchJson("/api/v1/conversations/{$c->id}/rooms/{$room->id}", ['translation' => true])
        ->assertJsonValidationErrors('translation');
});

it('translates new messages into both teams\' languages once switched on', function () {
    Event::fake([ChatMessageTranslated::class, ChatMessageSent::class, ConversationUpdated::class, ChatRoomUpdated::class]);
    $c = chat(acmePro: true, hanbitPro: true);
    $room = $c->rooms()->first();
    $url = "/api/v1/conversations/{$c->id}/rooms/{$room->id}";

    $this->actingAs($this->alice)->getJson("/api/v1/conversations/{$c->id}")->assertJsonPath('data.translation.available', true);
    $this->patchJson($url, ['translation' => true])->assertNoContent();

    // The fake translator can't detect languages, so Alice's message gets both.
    $this->postJson("{$url}/messages", ['body' => 'Wir brauchen 10.000 Stück.'])->assertCreated();
    expect(MessageTranslation::pluck('body', 'locale')->all())->toBe([
        'ko' => '[KO] Wir brauchen 10.000 Stück.',
        'de' => '[DE] Wir brauchen 10.000 Stück.',
    ]);
    Event::assertDispatched(ChatMessageTranslated::class, 2);

    // Each reader gets the translation into their own account language.
    $this->actingAs($this->bob)->getJson("{$url}/messages")
        ->assertJsonPath('data.1.translation.body', '[KO] Wir brauchen 10.000 Stück.')
        ->assertJsonPath('data.1.body', 'Wir brauchen 10.000 Stück.');

    // Counted for the company that wrote it.
    $remaining = app(ChatTranslation::class)->remaining($c->initiator);
    expect($remaining)->toBe(Plan::for($c->initiator)->limit('chat_translation_characters') - 2 * mb_strlen('Wir brauchen 10.000 Stück.'));
});

it('skips the language a message is already written in', function () {
    Event::fake([ChatMessageTranslated::class, ChatMessageSent::class, ConversationUpdated::class]);
    $this->mock(Translator::class)
        ->shouldReceive('translateDetecting')->once()->with('Wir brauchen Muster.', 'ko')
        ->andReturn(['text' => '샘플이 필요합니다.', 'source' => 'de']);
    $c = chat(acmePro: true, hanbitPro: true);
    $room = $c->rooms()->first();
    $room->forceFill(['translation_enabled' => true])->save();

    $this->actingAs($this->alice)->postJson("/api/v1/conversations/{$c->id}/rooms/{$room->id}/messages", ['body' => 'Wir brauchen Muster.'])->assertCreated();

    expect(MessageTranslation::pluck('body', 'locale')->all())->toBe(['ko' => '샘플이 필요합니다.'])
        ->and($room->messages()->latest('id')->first()->source_locale)->toBe('de');
});

it('stops translating when the allowance is used up or a company leaves Pro', function () {
    Event::fake([ChatMessageTranslated::class, ChatMessageSent::class, ConversationUpdated::class]);
    $c = chat(acmePro: true, hanbitPro: true);
    $room = $c->rooms()->first();
    $room->forceFill(['translation_enabled' => true])->save();
    $url = "/api/v1/conversations/{$c->id}/rooms/{$room->id}/messages";

    app(ChatTranslation::class)->record($c->initiator, (int) Plan::for($c->initiator)->limit('chat_translation_characters'));
    $this->actingAs($this->alice)->postJson($url, ['body' => 'Hallo'])->assertCreated();
    expect(MessageTranslation::count())->toBe(0);
    $this->getJson("/api/v1/conversations/{$c->id}")->assertJsonPath('data.translation.limit_reached', true);

    // Bob's company still has its allowance, until it cancels Pro.
    $this->actingAs($this->bob)->postJson($url, ['body' => '안녕하세요'])->assertCreated();
    expect(MessageTranslation::count())->toBe(2);

    $c->recipient->subscriptions()->update(['stripe_status' => 'canceled', 'ends_at' => now()->subDay()]);
    $this->postJson($url, ['body' => '감사합니다'])->assertCreated();
    expect(MessageTranslation::count())->toBe(2);
});
