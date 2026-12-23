<?php

use App\Models\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Sentry\Event as SentryEvent;
use Sentry\SentrySdk;
use Sentry\State\HubInterface;

/** Errors reach Sentry and the logs without personal data. */
beforeEach(function () {
    $this->existing = User::factory()->create(['email' => 'alice@acme.example']);

    // A request that fails in the database with personal data in its values and body.
    Route::post('/api/test/failing-insert', function () {
        DB::table('users')->insert([
            'name' => request('name'), 'email' => request('email'), 'password' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    })->middleware('api');
});

it('logs database errors without the values', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
        $logged[] = $e->message.' '.json_encode(array_map(fn ($v) => $v instanceof Throwable ? $v->getMessage() : $v, $e->context));
    });

    $this->postJson('/api/test/failing-insert', ['name' => 'Alice Example', 'email' => 'alice@acme.example'])->assertServerError();

    expect($logged)->not->toBeEmpty()
        ->and(implode("\n", $logged))->toContain('SQLSTATE 23505')
        ->not->toContain('alice@acme.example')
        ->not->toContain('Alice Example');
});

it('sends Sentry no request bodies and no SQL values', function () {
    $events = [];
    config([
        'sentry.dsn' => 'https://public@sentry.invalid/1',
        'sentry.before_send' => function (SentryEvent $event) use (&$events) {
            $events[] = $event;

            return null; // captured here, never sent
        },
    ]);
    app()->forgetInstance('sentry');
    app()->forgetInstance(HubInterface::class);
    SentrySdk::setCurrentHub(app('sentry'));

    $this->postJson('/api/test/failing-insert', ['name' => 'Alice Example', 'email' => 'alice@acme.example'])->assertServerError();

    expect($events)->toHaveCount(1);
    $request = $events[0]->getRequest();
    $payload = json_encode([$request, array_map(fn ($e) => $e->getValue(), $events[0]->getExceptions())]);
    expect($request)->not->toHaveKey('data')
        ->and($payload)->toContain('SQLSTATE 23505')
        ->not->toContain('alice@acme.example')
        ->not->toContain('Alice Example');
});
