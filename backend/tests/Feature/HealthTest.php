<?php

use App\Health\Heartbeat;

it('reports healthy', function () {
    $this->get('/up')->assertOk();
});

it('responds with JSON at the root', function () {
    $this->getJson('/')->assertOk()->assertJsonStructure(['name', 'api']);
});

it('reports the services uptime monitors care about', function () {
    Http::fake(['*/health' => Http::response(['status' => 'available'])]);
    Heartbeat::beat(); // the scheduler's beat; the queue runs it right away in tests

    $this->getJson('/api/health')->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks', ['database' => true, 'cache' => true, 'search' => true, 'scheduler' => true, 'queue' => true]);

    // A queue worker that stopped 10 minutes ago.
    Cache::put(Heartbeat::QUEUE, now()->subMinutes(10)->getTimestamp());
    $this->getJson('/api/health')->assertStatus(503)->assertJsonPath('checks.queue', false);
});

it('is rate limited, since every call reaches the database and the search engine', function () {
    for ($i = 0; $i < 60; $i++) {
        $this->getJson('/api/health');
    }
    $this->getJson('/api/health')->assertTooManyRequests();
});
