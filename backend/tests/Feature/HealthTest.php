<?php

use App\Health\Heartbeat;
use App\Http\Controllers\HealthController;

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
        ->assertJsonPath('checks', ['database' => true, 'cache' => true, 'search' => true, 'scheduler' => true, 'attachments' => true, 'queue' => true]);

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

it('fails in production until attachments are on a private bucket of their own', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['media.disk' => 's3', 'filesystems.disks.s3.bucket' => 'pogo-media']);

    config(['messaging.disk' => 'local']);
    expect(HealthController::attachmentsArePrivate())->toBeFalse();

    config(['messaging.disk' => 'attachments', 'filesystems.disks.attachments.bucket' => 'pogo-media']);
    expect(HealthController::attachmentsArePrivate())->toBeFalse(); // the public media bucket

    config(['filesystems.disks.attachments.bucket' => 'pogo-attachments']);
    expect(HealthController::attachmentsArePrivate())->toBeTrue();
});

it('sends security headers, and a no-script policy on API responses', function () {
    $response = $this->getJson('/api/v1/taxonomy')->assertOk();

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($response->headers->get('Content-Security-Policy'))->toContain("default-src 'none'")
        ->and($response->headers->has('X-Powered-By'))->toBeFalse()
        ->and($response->headers->has('Strict-Transport-Security'))->toBeFalse(); // only over HTTPS

    $secure = $this->getJson('https://localhost/api/v1/taxonomy');
    expect($secure->headers->get('Strict-Transport-Security'))->toContain('max-age=63072000');
});
