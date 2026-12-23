<?php

namespace App\Team;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Notifications\TeamInvitation;
use App\Plans\Plan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * A company's team: inviting people, changing roles, removing members.
 *
 * Owners manage everyone; admins invite and remove plain members; anyone can
 * leave. A company always keeps at least one owner.
 */
class TeamService
{
    /** Minutes before the same invitation can be emailed again. */
    public const RESEND_AFTER_MINUTES = 10;

    /** Invite someone, or renew and resend their open invitation. */
    public function invite(Company $company, User $inviter, string $email, CompanyRole $role): CompanyInvitation
    {
        $email = mb_strtolower(trim($email));
        $inviterRole = $company->roleOf($inviter);

        if ($role === CompanyRole::Owner || ! $inviterRole?->canEdit() || ($inviterRole === CompanyRole::Admin && $role !== CompanyRole::Member)) {
            abort(403);
        }
        if ($company->members()->whereRaw('lower(users.email) = ?', [$email])->exists()) {
            $this->fail('email', 'team_already_member');
        }

        $invitation = $company->invitations()->firstOrNew(['email' => $email]);
        // Resending is for a lost email, not a way to send the same address mail after mail.
        if ($invitation->exists && $invitation->updated_at?->gt(now()->subMinutes(self::RESEND_AFTER_MINUTES))) {
            $this->fail('email', 'team_invitation_recent');
        }
        if (! $invitation->exists) {
            if ($company->invitations()->active()->count() >= config('plans.max_pending_invitations')) {
                $this->fail('email', 'team_too_many_invitations');
            }
            $this->ensureRoom($company, extra: 1);
        }

        $invitation->fill(['role' => $role, 'expires_at' => now()->addDays((int) config('plans.invitation_days'))]);
        $invitation->inviter()->associate($inviter);
        $invitation->save();

        // In the invitee's language if they have an account, else in the inviter's.
        $locale = User::whereRaw('lower(email) = ?', [$email])->value('locale') ?? $inviter->locale;
        Notification::route('mail', $email)->notify((new TeamInvitation($invitation))->locale($locale));

        return $invitation;
    }

    public function accept(CompanyInvitation $invitation, User $user): Company
    {
        $company = $invitation->company;

        DB::transaction(function () use ($invitation, $user, $company) {
            if (! $company->members()->whereKey($user->id)->exists()) {
                $this->ensureRoom($company);
                $company->members()->attach($user, ['role' => $invitation->role->value]);
            }
            $invitation->delete();
        });

        return $company;
    }

    public function changeRole(Company $company, User $actor, User $member, CompanyRole $role): void
    {
        abort_unless($company->roleOf($actor) === CompanyRole::Owner, 403);
        $current = $company->roleOf($member) ?? abort(404);

        if ($current === CompanyRole::Owner && $role !== CompanyRole::Owner) {
            $this->keepAnOwner($company);
        }

        $company->members()->updateExistingPivot($member->id, ['role' => $role->value]);
    }

    public function remove(Company $company, User $actor, User $member): void
    {
        $actorRole = $company->roleOf($actor);
        $memberRole = $company->roleOf($member) ?? abort(404);

        $allowed = $actor->is($member)
            || $actorRole === CompanyRole::Owner
            || ($actorRole === CompanyRole::Admin && $memberRole === CompanyRole::Member);
        abort_unless($allowed, 403);

        if ($memberRole === CompanyRole::Owner) {
            $this->keepAnOwner($company);
        }

        $company->members()->detach($member->id);
    }

    /** Fails if the plan's team size would be exceeded (members plus open invitations). */
    private function ensureRoom(Company $company, int $extra = 0): void
    {
        $limit = Plan::for($company)->limit('team_members');
        if ($limit === null) {
            return;
        }

        $taken = $company->members()->count() + $company->invitations()->active()->count() + $extra;
        if ($taken > $limit) {
            $this->fail('email', 'team_member_limit', ['max' => $limit]);
        }
    }

    private function keepAnOwner(Company $company): void
    {
        if ($company->members()->wherePivot('role', CompanyRole::Owner->value)->count() <= 1) {
            $this->fail('role', 'team_last_owner');
        }
    }

    /**
     * @param  array<string, mixed>  $replace
     */
    private function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __("api.{$key}", $replace)]);
    }
}
