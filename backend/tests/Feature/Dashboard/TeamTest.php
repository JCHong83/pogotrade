<?php

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Notifications\TeamInvitation;
use App\Team\TeamService;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->withHeader('Referer', 'http://localhost:3000');
    $this->owner = User::factory()->create(['locale' => 'de']);
    $this->company = Company::factory()->published()->ownedBy($this->owner)->create(['claimed_at' => now()]);
});

function teamUrl(string $path = ''): string
{
    return '/api/v1/manage/companies/'.test()->company->id.$path;
}

function addMember(CompanyRole $role, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    test()->company->members()->attach($user, ['role' => $role->value]);

    return $user;
}

it('invites someone who accepts and then shares the inbox', function () {
    $this->actingAs($this->owner)
        ->postJson(teamUrl('/invitations'), ['email' => 'Mina@Example.com', 'role' => 'admin'])
        ->assertCreated();

    Notification::assertSentTo(new AnonymousNotifiable, TeamInvitation::class,
        fn (TeamInvitation $n, array $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'mina@example.com' && $n->locale === 'de');
    $this->getJson(teamUrl('/team'))->assertJsonPath('data.invitations.0.email', 'mina@example.com');

    $mina = User::factory()->create(['email' => 'mina@example.com', 'locale' => 'ko']);
    $this->actingAs($mina);
    $id = $this->getJson('/api/v1/invitations')
        ->assertJsonPath('data.0.company.name', $this->company->name)
        ->assertJsonPath('data.0.role', 'admin')
        ->json('data.0.id');

    $this->postJson("/api/v1/invitations/{$id}/accept")->assertJsonPath('data.company_id', $this->company->id);

    expect($this->company->roleOf($mina))->toBe(CompanyRole::Admin)
        ->and(CompanyInvitation::count())->toBe(0);
    $this->getJson('/api/v1/conversations/counts')->assertJsonPath("data.{$this->company->id}.requests", 0);
    $this->getJson(teamUrl('/dashboard'))->assertOk();
});

it('only lets the invited email accept, before the invitation expires', function () {
    $this->actingAs($this->owner)->postJson(teamUrl('/invitations'), ['email' => 'mina@example.com', 'role' => 'member']);
    $invitation = CompanyInvitation::sole();

    $this->actingAs(User::factory()->create())->postJson("/api/v1/invitations/{$invitation->id}/accept")->assertNotFound();
    $this->actingAs(User::factory()->unverified()->create(['email' => 'mina@example.com']))
        ->postJson("/api/v1/invitations/{$invitation->id}/accept")->assertForbidden();

    $mina = User::factory()->create(['email' => 'MINA@example.com']);
    $this->travel(15)->days();
    $this->actingAs($mina)->postJson("/api/v1/invitations/{$invitation->id}/accept")->assertNotFound();
});

it('renews an open invitation instead of duplicating it and refuses current members', function () {
    $this->actingAs($this->owner);
    $this->postJson(teamUrl('/invitations'), ['email' => 'mina@example.com', 'role' => 'member'])->assertCreated();

    // Not emailed again straight away (resending isn't a way to flood an inbox).
    $this->postJson(teamUrl('/invitations'), ['email' => 'mina@example.com', 'role' => 'admin'])
        ->assertJsonValidationErrors(['email' => __('api.team_invitation_recent')]);
    Notification::assertSentTimes(TeamInvitation::class, 1);

    $this->travel(TeamService::RESEND_AFTER_MINUTES + 1)->minutes();
    $this->postJson(teamUrl('/invitations'), ['email' => 'mina@example.com', 'role' => 'admin'])->assertCreated();

    expect(CompanyInvitation::sole()->role)->toBe(CompanyRole::Admin);
    Notification::assertSentTimes(TeamInvitation::class, 2);

    $this->postJson(teamUrl('/invitations'), ['email' => strtoupper($this->owner->email), 'role' => 'member'])
        ->assertJsonValidationErrors('email');
    $this->postJson(teamUrl('/invitations'), ['email' => 'x@example.com', 'role' => 'owner'])
        ->assertJsonValidationErrors('role');
});

it('applies the plan\'s team size', function () {
    config(['plans.plans.free.limits.team_members' => 2]);
    $this->actingAs($this->owner);

    $this->postJson(teamUrl('/invitations'), ['email' => 'a@example.com', 'role' => 'member'])->assertCreated();
    $this->postJson(teamUrl('/invitations'), ['email' => 'b@example.com', 'role' => 'member'])->assertJsonValidationErrors('email');
});

it('lets admins invite and remove members only', function () {
    $admin = addMember(CompanyRole::Admin);
    $member = addMember(CompanyRole::Member);
    $otherAdmin = addMember(CompanyRole::Admin);
    $this->actingAs($admin);

    $this->postJson(teamUrl('/invitations'), ['email' => 'a@example.com', 'role' => 'member'])->assertCreated();
    $this->postJson(teamUrl('/invitations'), ['email' => 'b@example.com', 'role' => 'admin'])->assertForbidden();
    $this->patchJson(teamUrl("/members/{$member->id}"), ['role' => 'admin'])->assertForbidden();
    $this->deleteJson(teamUrl("/members/{$otherAdmin->id}"))->assertForbidden();
    $this->deleteJson(teamUrl("/members/{$member->id}"))->assertNoContent();

    expect($this->company->roleOf($member))->toBeNull();

    // Plain members see the team but not the invitations, and can't invite.
    $this->actingAs(addMember(CompanyRole::Member));
    $this->getJson(teamUrl('/team'))->assertJsonCount(4, 'data.members')->assertJsonPath('data.invitations', []);
    $this->postJson(teamUrl('/invitations'), ['email' => 'c@example.com', 'role' => 'member'])->assertForbidden();
});

it('always keeps an owner, while owners can hand over and leave', function () {
    $this->actingAs($this->owner);
    $this->deleteJson(teamUrl("/members/{$this->owner->id}"))->assertJsonValidationErrors('role');

    $admin = addMember(CompanyRole::Admin);
    $this->patchJson(teamUrl("/members/{$this->owner->id}"), ['role' => 'admin'])->assertJsonValidationErrors('role');
    $this->patchJson(teamUrl("/members/{$admin->id}"), ['role' => 'owner'])->assertNoContent();
    $this->deleteJson(teamUrl("/members/{$this->owner->id}"))->assertNoContent();

    expect($this->company->roleOf($this->owner))->toBeNull()
        ->and($this->company->roleOf($admin))->toBe(CompanyRole::Owner);
});

it('lets members leave and lets the invitee decline', function () {
    $member = addMember(CompanyRole::Member);
    $this->actingAs($member)->deleteJson(teamUrl("/members/{$member->id}"))->assertNoContent();
    $this->getJson(teamUrl('/team'))->assertForbidden();

    $this->actingAs($this->owner)->postJson(teamUrl('/invitations'), ['email' => $member->email, 'role' => 'member']);
    $id = CompanyInvitation::sole()->id;
    $this->actingAs($member)->postJson("/api/v1/invitations/{$id}/decline")->assertNoContent();
    expect(CompanyInvitation::count())->toBe(0);
});

it('cancels invitations', function () {
    $this->actingAs($this->owner)->postJson(teamUrl('/invitations'), ['email' => 'a@example.com', 'role' => 'member']);
    $this->deleteJson(teamUrl('/invitations/'.CompanyInvitation::sole()->id))->assertNoContent();
    expect(CompanyInvitation::count())->toBe(0);
});
