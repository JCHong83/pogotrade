<?php

use App\Billing\Revenue;
use App\Companies\CompanyRemover;
use App\Enums\ClaimMethod;
use App\Enums\ClaimStatus;
use App\Enums\CompanyRole;
use App\Enums\ConversationStatus;
use App\Enums\ReportStatus;
use App\Filament\Pages\Taxonomy;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\CompanyClaims\Pages\ListCompanyClaims;
use App\Filament\Resources\ImportRuns\Pages\ListImportRuns;
use App\Filament\Resources\Reports\Pages\ListReports;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Filament\Resources\Subscriptions\SubscriptionStats;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Widgets\PlatformStats;
use App\Filament\Widgets\SignupsChart;
use App\Models\AdminAudit;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\Conversation;
use App\Models\ImportRun;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ClaimDecided;
use App\Notifications\CompanyModerated;
use Filament\Events\ServingFilament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);

    $this->owner = User::factory()->create();
    $this->acme = Company::factory()->published()->ownedBy($this->owner)->create(['name' => 'Acme', 'claimed_at' => now()]);
});

function conversationWith(Company $from, Company $to, ConversationStatus $status = ConversationStatus::Open): Conversation
{
    $conversation = new Conversation;
    $conversation->forceFill([
        'initiator_company_id' => $from->id,
        'recipient_company_id' => $to->id,
        'initiator_user_id' => $from->members()->value('users.id'),
        'purpose' => 'buying',
        'subject' => 'Parts',
        'status' => $status,
    ])->save();
    $room = $conversation->rooms()->create(['title' => 'Parts']);
    $conversation->messages()->forceCreate(['chat_room_id' => $room->id, 'company_id' => $from->id, 'body' => 'Buy cheap watches now']);

    return $conversation;
}

it('lets only platform admins with a verified email in', function () {
    $this->get('/admin')->assertOk();

    $this->actingAs($this->owner)->get('/admin')->assertForbidden();
    $this->actingAs(User::factory()->admin()->unverified()->create())->get('/admin')->assertForbidden();
    auth()->logout();
    $this->get('/admin')->assertRedirect('/admin/login');

    // An admin who hasn't set up the second factor is sent to set it up first.
    $this->actingAs(User::factory()->admin()->create(['has_email_authentication' => false]))->get('/admin')
        ->assertRedirectContains('multi-factor-authentication');
});

it('answers only from the allowed IPs, when they are set', function () {
    config(['auth.admin_allowed_ips' => ['10.0.0.0/8']]);
    $this->get('/admin')->assertNotFound();
    $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])->get('/admin')->assertOk();
});

it('renders every page of the dashboard', function () {
    foreach (['/admin', '/admin/users', '/admin/companies', "/admin/companies/{$this->acme->id}", "/admin/companies/{$this->acme->id}/edit",
        '/admin/company-claims', '/admin/reports', '/admin/import-runs', '/admin/subscriptions', '/admin/taxonomy', '/admin/admin-audits'] as $url) {
        $this->get($url)->assertOk();
    }
    Livewire::test(PlatformStats::class)->assertSee('Contact requests (30 days)');
    Livewire::test(SignupsChart::class)->assertOk();
    Livewire::test(Taxonomy::class)->assertSee('electronics');
});

it('lists and filters users and companies', function () {
    $suspended = Company::factory()->published()->create(['name' => 'Shady Ltd', 'suspended_at' => now()]);

    Livewire::test(ListUsers::class)->assertCanSeeTableRecords([$this->admin, $this->owner]);
    Livewire::test(ListCompanies::class)
        ->assertCanSeeTableRecords([$this->acme, $suspended])
        ->filterTable('suspended_at', true)
        ->assertCanSeeTableRecords([$suspended])
        ->assertCanNotSeeTableRecords([$this->acme]);
});

it('protects admins and only owners from deletion', function () {
    $member = User::factory()->create();
    $this->acme->members()->attach($member, ['role' => CompanyRole::Member->value]);

    expect(UserResource::canDelete($this->admin))->toBeFalse()
        ->and(UserResource::canDelete($this->owner))->toBeFalse()
        ->and(UserResource::canDelete($member))->toBeTrue();
});

it('deletes a company the same way its owner would: subscription cancelled, images removed', function () {
    $remover = $this->mock(CompanyRemover::class);
    $remover->shouldReceive('delete')->once()->withArgs(fn (Company $c) => $c->is($this->acme))
        ->andReturnUsing(fn (Company $c) => $c->delete());

    Livewire::test(EditCompany::class, ['record' => $this->acme->getRouteKey()])->callAction('delete');

    expect(Company::find($this->acme->id))->toBeNull();
});

it('deletes a user the same way as their own account deletion: sessions and invitations go too', function () {
    $user = User::factory()->create(['email' => 'mina@example.com']);
    $this->acme->invitations()->forceCreate(['email' => 'mina@example.com', 'role' => 'member', 'expires_at' => now()->addDay()]);
    DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])->callAction('delete');

    expect(User::find($user->id))->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and($this->acme->invitations()->exists())->toBeFalse();
});

it('verifies a company and emails the owners', function () {
    ServingFilament::dispatch(); // what the panel's middleware does on every admin request
    Livewire::test(ViewCompany::class, ['record' => $this->acme->getRouteKey()])->callAction('verify');

    expect($this->acme->fresh()->verified_at)->not->toBeNull()
        ->and($this->acme->fresh()->verified_by)->toBe($this->admin->id);
    Notification::assertSentTo($this->owner, CompanyModerated::class, fn ($n) => $n->kind === CompanyModerated::VERIFIED);

    // The audit log records who did it.
    $audit = AdminAudit::where('subject_type', 'Company')->where('subject_id', $this->acme->id)->sole();
    expect($audit->user_id)->toBe($this->admin->id)
        ->and($audit->action)->toBe('updated')
        ->and($audit->subject_label)->toBe('Acme')
        ->and($audit->changes['fields'])->toContain('verified_at', 'verified_by')
        ->and($audit->changes['values'])->toHaveKey('verified_at');
});

it('audits only the admin panel', function () {
    $this->acme->update(['name' => 'Acme Two']); // e.g. the owner in the API, or a job

    expect(AdminAudit::count())->toBe(0);
});

it('suspends a company: hidden, its requests withdrawn, unable to write', function () {
    $other = Company::factory()->published()->ownedBy(User::factory()->create())->create(['claimed_at' => now()]);
    $pending = conversationWith($this->acme, $other, ConversationStatus::Pending);
    $third = Company::factory()->published()->ownedBy(User::factory()->create())->create(['claimed_at' => now()]);
    $open = conversationWith($third, $this->acme); // one active thread per pair

    Livewire::test(ViewCompany::class, ['record' => $this->acme->getRouteKey()])
        ->callAction('suspend', ['reason' => 'Fake listings'])
        ->assertHasNoActionErrors();

    $acme = $this->acme->fresh();
    expect($acme->isSuspended())->toBeTrue()
        ->and($acme->isPublished())->toBeFalse()
        ->and(Company::published()->whereKey($acme->id)->exists())->toBeFalse()
        ->and($acme->shouldBeSearchable())->toBeFalse()
        ->and($pending->fresh()->status)->toBe(ConversationStatus::Declined);
    Notification::assertSentTo($this->owner, CompanyModerated::class, fn ($n) => $n->kind === CompanyModerated::SUSPENDED && $n->reason === 'Fake listings');

    $this->withHeader('Referer', 'http://localhost:3000')->actingAs($this->owner);
    $this->getJson("/api/v1/companies/{$acme->slug}")->assertNotFound();
    $this->postJson("/api/v1/conversations/{$open->id}/rooms/{$open->rooms()->first()->id}/messages", ['body' => 'Hi', 'company_id' => $acme->id])->assertForbidden();
    $this->postJson("/api/v1/companies/{$other->slug}/contact", [
        'from_company_id' => $acme->id, 'purpose' => 'buying', 'subject' => 'Hello there', 'message' => str_repeat('Long enough message. ', 3),
    ])->assertUnprocessable();
    $this->patchJson("/api/v1/manage/companies/{$acme->id}", ['status' => 'published'])->assertUnprocessable();

    $this->actingAs($this->admin);
    Livewire::test(ViewCompany::class, ['record' => $acme->getRouteKey()])->callAction('reinstate');
    expect($acme->fresh()->isPublished())->toBeTrue();
});

it('approves and rejects claims from the queue', function () {
    $imported = Company::factory()->published()->create(['origin' => 'imported']);
    $first = CompanyClaim::forceCreate(['company_id' => $imported->id, 'user_id' => User::factory()->create()->id, 'method' => ClaimMethod::Review, 'status' => ClaimStatus::Pending, 'message' => 'I run it']);
    $second = CompanyClaim::forceCreate(['company_id' => $imported->id, 'user_id' => User::factory()->create()->id, 'method' => ClaimMethod::Review, 'status' => ClaimStatus::Pending, 'message' => 'Me too']);

    Livewire::test(ListCompanyClaims::class)
        ->assertCanSeeTableRecords([$first, $second])
        ->callTableAction('approve', $first);

    expect($first->fresh()->status)->toBe(ClaimStatus::Approved)
        ->and($second->fresh()->status)->toBe(ClaimStatus::Rejected)
        ->and($imported->fresh()->isClaimed())->toBeTrue()
        ->and($first->fresh()->reviewed_by)->toBe($this->admin->id);
    Notification::assertSentTo($second->user, ClaimDecided::class);
});

it('moderates reports: dismiss, or suspend the reported company', function () {
    $reporter = Company::factory()->published()->ownedBy(User::factory()->create())->create(['claimed_at' => now()]);
    $conversation = conversationWith($this->acme, $reporter);
    $report = fn () => tap(new Report(['reason' => 'spam', 'details' => 'Spam']), function (Report $r) use ($conversation, $reporter) {
        $r->forceFill(['conversation_id' => $conversation->id, 'reporter_user_id' => $reporter->members()->value('users.id'), 'reporter_company_id' => $reporter->id, 'reported_company_id' => $this->acme->id])->save();
    });
    $first = $report();
    $second = $report();

    Livewire::test(ListReports::class)
        ->assertCanSeeTableRecords([$first, $second])
        ->mountTableAction('view', $first)
        ->assertMountedActionModalSee(['Buy cheap watches now', 'Spam']);

    Livewire::test(ListReports::class)->callTableAction('dismiss', $first, ['note' => 'Fine']);
    expect($first->fresh()->status)->toBe(ReportStatus::Dismissed)
        ->and($first->fresh()->resolution)->toBe('Fine');

    $third = $report();
    Livewire::test(ListReports::class)->callTableAction('suspendCompany', $second, ['reason' => 'Spam']);
    expect($this->acme->fresh()->isSuspended())->toBeTrue()
        ->and($second->fresh()->status)->toBe(ReportStatus::Resolved)
        ->and($third->fresh()->status)->toBe(ReportStatus::Resolved)
        ->and($first->fresh()->status)->toBe(ReportStatus::Dismissed);
});

it('shows subscriptions with the estimated recurring revenue', function () {
    Company::factory()->pro()->create();
    $yearly = Company::factory()->pro()->create();
    $yearly->subscriptions()->update(['stripe_price' => 'price_pro_year']);
    $cancelling = Company::factory()->pro()->create();
    $cancelling->subscriptions()->update(['ends_at' => now()->addDays(10)]);

    // €29 + €290/12 = €53.17; the cancelling one doesn't recur.
    expect(Revenue::monthlyRecurring())->toBe(5317);
    Livewire::test(ListSubscriptions::class)->assertCountTableRecords(3);
    Livewire::test(SubscriptionStats::class)->assertSee('€53')->assertSee('2 monthly · 1 yearly');
});

it('lists import runs', function () {
    $run = ImportRun::create(['source' => 'kr-registry', 'file' => 'kr.jsonl', 'status' => 'completed', 'counts' => ['created' => 5, 'invalid' => 1], 'started_at' => now()]);

    Livewire::test(ListImportRuns::class)->assertCanSeeTableRecords([$run])->assertSee('kr-registry');
});
