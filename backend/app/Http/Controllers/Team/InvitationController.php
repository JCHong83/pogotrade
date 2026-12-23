<?php

namespace App\Http\Controllers\Team;

use App\Http\Controllers\Controller;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Team\TeamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Invitations to join a team, seen by the person invited. */
class InvitationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $invitations = CompanyInvitation::for($user)->with(['company', 'inviter'])->latest()->get();

        return response()->json(['data' => $invitations->map(fn (CompanyInvitation $i) => [
            'id' => $i->id,
            'company' => ['id' => $i->company->id, 'name' => $i->company->name, 'slug' => $i->company->slug],
            'role' => $i->role,
            'invited_by' => $i->inviter?->name,
            'expires_at' => $i->expires_at,
        ])->all()]);
    }

    public function accept(Request $request, int $invitation, TeamService $team): JsonResponse
    {
        $company = $team->accept($this->find($request, $invitation), $request->user());

        return response()->json(['data' => ['company_id' => $company->id]]);
    }

    public function decline(Request $request, int $invitation): Response
    {
        $this->find($request, $invitation)->delete();

        return response()->noContent();
    }

    /** Only open invitations to the user's own verified email exist for them. */
    private function find(Request $request, int $id): CompanyInvitation
    {
        /** @var User $user */
        $user = $request->user();

        return CompanyInvitation::for($user)->findOrFail($id);
    }
}
