<?php

namespace App\Http\Controllers\Team;

use App\Enums\CompanyRole;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Plans\Plan;
use App\Team\TeamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** A company's team members and the invitations it has sent. */
class TeamController extends Controller
{
    public function __construct(private TeamService $team) {}

    public function show(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('manage', $company);
        /** @var User $user */
        $user = $request->user();
        $role = $company->roleOf($user);

        $members = $company->members()->orderBy('company_user.created_at')->get()->map(fn (User $m) => [
            'id' => $m->id,
            'name' => $m->name,
            'email' => $m->email,
            'role' => $m->getRelationValue('pivot')->getAttribute('role'),
            'joined_at' => $m->getRelationValue('pivot')->getAttribute('created_at'),
            'you' => $m->is($user),
        ]);

        // Who was invited is only for those who can invite.
        $invitations = $role?->canEdit()
            ? $company->invitations()->with('inviter')->latest()->get()->map(fn (CompanyInvitation $i) => [
                'id' => $i->id,
                'email' => $i->email,
                'role' => $i->role,
                'invited_by' => $i->inviter?->name,
                'expires_at' => $i->expires_at,
                'expired' => $i->isExpired(),
            ])
            : [];

        return response()->json(['data' => [
            'company' => ['id' => $company->id, 'name' => $company->name, 'slug' => $company->slug],
            'role' => $role,
            'members' => $members,
            'invitations' => $invitations,
            'limit' => Plan::for($company)->limit('team_members'),
        ]]);
    }

    public function invite(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('manageTeam', $company);
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::in([CompanyRole::Admin->value, CompanyRole::Member->value])],
        ]);

        /** @var User $user */
        $user = $request->user();
        $invitation = $this->team->invite($company, $user, $data['email'], CompanyRole::from($data['role']));

        return response()->json(['data' => ['id' => $invitation->id, 'email' => $invitation->email]], 201);
    }

    public function cancel(Company $company, int $invitation): Response
    {
        Gate::authorize('manageTeam', $company);
        $company->invitations()->findOrFail($invitation)->delete();

        return response()->noContent();
    }

    public function updateMember(Request $request, Company $company, User $member): Response
    {
        Gate::authorize('manage', $company);
        $data = $request->validate(['role' => ['required', Rule::enum(CompanyRole::class)]]);
        /** @var User $user */
        $user = $request->user();
        $this->team->changeRole($company, $user, $member, CompanyRole::from($data['role']));

        return response()->noContent();
    }

    /** Remove someone from the team, or leave it yourself. */
    public function removeMember(Request $request, Company $company, User $member): Response
    {
        Gate::authorize('manage', $company);
        /** @var User $user */
        $user = $request->user();
        $this->team->remove($company, $user, $member);

        return response()->noContent();
    }
}
