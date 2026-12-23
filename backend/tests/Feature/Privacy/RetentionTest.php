<?php

use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\Conversation;
use App\Models\ImportRun;
use App\Models\RemovalRequest;
use App\Models\Report;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->company = Company::factory()->published()->create(['name' => 'Klein GmbH']);
    $this->user = User::factory()->create();
});

function removalRequest(string $status, ?CarbonInterface $reviewedAt): RemovalRequest
{
    return RemovalRequest::forceCreate([
        'company_id' => test()->company->id, 'company_name' => 'Klein GmbH', 'name' => 'Hans Klein', 'email' => 'hans@example.com',
        'relationship' => 'owner', 'reason' => 'Please remove us.', 'locale' => 'de', 'status' => $status, 'reviewed_at' => $reviewedAt,
    ]);
}

it('blanks the requester of removal requests a year after the decision', function () {
    $old = removalRequest('removed', now()->subMonths(13));
    $recent = removalRequest('rejected', now()->subMonths(2));
    $pending = removalRequest('pending', null);

    $this->artisan('privacy:prune')->assertSuccessful();

    expect($old->fresh()->only('name', 'email', 'reason'))->toBe(['name' => '', 'email' => '', 'reason' => ''])
        ->and($old->fresh()->company_name)->toBe('Klein GmbH') // proof the request was handled
        ->and($recent->fresh()->email)->toBe('hans@example.com')
        ->and($pending->fresh()->email)->toBe('hans@example.com');
});

it('removes old claim messages and report details', function () {
    $claim = fn (string $status, $at) => CompanyClaim::forceCreate([
        'company_id' => $this->company->id, 'user_id' => $this->user->id, 'method' => 'review', 'status' => $status,
        'message' => 'I am the director.', 'reviewed_at' => $at,
    ]);
    $oldClaim = $claim('rejected', now()->subMonths(13));
    $openClaim = $claim('pending', null);

    $other = Company::factory()->published()->create();
    $conversation = (new Conversation)->forceFill([
        'initiator_company_id' => $other->id, 'recipient_company_id' => $this->company->id, 'purpose' => 'buying', 'subject' => 'x', 'status' => 'declined',
    ]);
    $conversation->save();
    $report = fn (string $status, $at) => Report::forceCreate([
        'conversation_id' => $conversation->id, 'reporter_company_id' => $this->company->id, 'reported_company_id' => $other->id,
        'reason' => 'spam', 'details' => 'Sent by John at +49 123', 'status' => $status, 'resolution' => 'Warned', 'reviewed_at' => $at,
    ]);
    $oldReport = $report('resolved', now()->subMonths(25));
    $recentReport = $report('dismissed', now()->subMonths(6));

    $this->artisan('privacy:prune')->assertSuccessful();

    expect($oldClaim->fresh()->message)->toBeNull()
        ->and($openClaim->fresh()->message)->toBe('I am the director.')
        ->and($oldReport->fresh()->only('details', 'resolution'))->toBe(['details' => null, 'resolution' => null])
        ->and($oldReport->fresh()->reason->value)->toBe('spam')
        ->and($recentReport->fresh()->details)->not->toBeNull();
});

it('deletes old import error files and expired sessions', function () {
    $file = tempnam(sys_get_temp_dir(), 'import').'.errors.jsonl';
    file_put_contents($file, '{"line":1}');
    $run = ImportRun::create(['source' => 't', 'file' => 'x.jsonl', 'status' => 'completed', 'error_file' => $file, 'started_at' => now()->subDays(40), 'finished_at' => now()->subDays(40)]);

    config(['session.driver' => 'database']);
    DB::table('sessions')->insert([
        ['id' => 'old', 'user_id' => $this->user->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->subDay()->getTimestamp()],
        ['id' => 'live', 'user_id' => $this->user->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->getTimestamp()],
    ]);

    $this->artisan('privacy:prune')->assertSuccessful();

    expect(is_file($file))->toBeFalse()
        ->and($run->fresh()->error_file)->toBeNull()
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['live']);
});

it('schedules the cleanups daily', function () {
    $events = collect(app(Schedule::class)->events())->map->command->implode("\n");

    expect($events)->toContain('privacy:prune')->toContain('auth:clear-resets')->toContain('queue:prune-failed --hours=720');
});
