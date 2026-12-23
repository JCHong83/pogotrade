<?php

namespace App\Http\Controllers\Dashboard;

use App\Analytics\CompanyStats;
use App\Enums\ConversationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Messaging\CompanyBadge;
use App\Media\ImageStore;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use App\Plans\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** A company's home for its team: visibility, inbox, profile, team and plan at a glance. */
class DashboardController extends Controller
{
    public const DAYS = 30;

    public function __invoke(Request $request, Company $company, CompanyStats $stats): JsonResponse
    {
        Gate::authorize('manage', $company);
        /** @var User $user */
        $user = $request->user();
        $role = $company->roleOf($user);
        $company->loadCount(['products', 'members']);

        $summary = $stats->summary($company, self::DAYS);
        $received = fn ($from, $to) => Conversation::where('recipient_company_id', $company->id)
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)->count();
        $start = now()->startOfDay()->subDays(self::DAYS - 1);
        $summary['totals']['contact_requests'] = $received($start, now()->addSecond());
        $summary['previous']['contact_requests'] = $received($start->copy()->subDays(self::DAYS), $start);

        $pending = Conversation::with('initiator')
            ->where('recipient_company_id', $company->id)
            ->where('status', ConversationStatus::Pending)
            ->latest()->limit(3)->get();

        $plan = Plan::for($company);
        $checks = $company->completenessChecks();

        return response()->json(['data' => [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'status' => $company->status,
                'logo' => app(ImageStore::class)->urls($company->logo_path, 'logo'),
                'role' => $role,
                'suspended' => $company->isSuspended(),
            ],
            'stats' => ['period_days' => self::DAYS, ...$summary],
            'inbox' => [
                ...Conversation::countsFor($company),
                'recent_requests' => $pending->map(fn (Conversation $c) => [
                    'id' => $c->id,
                    'subject' => $c->subject,
                    'purpose' => $c->purpose,
                    'company' => CompanyBadge::from($c->initiator),
                    'created_at' => $c->created_at,
                ])->all(),
            ],
            'completeness' => [
                'score' => $company->completeness(),
                'checks' => collect($checks)->map(fn (array $c, string $key) => ['key' => $key, ...$c])->values()->all(),
            ],
            'team' => [
                'members' => $company->members_count,
                'invitations' => $role?->canEdit() ? $company->invitations()->active()->count() : null,
            ],
            'plan' => [
                'key' => $plan->key,
                'usage' => [
                    'daily_requests' => ['used' => $company->contactRequestsSentToday(), 'limit' => $plan->limit('daily_requests')],
                    'team_members' => ['used' => $company->members_count, 'limit' => $plan->limit('team_members')],
                    'products' => ['used' => $company->products_count, 'limit' => $plan->limit('products')],
                ],
            ],
        ]]);
    }
}
