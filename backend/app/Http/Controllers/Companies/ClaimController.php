<?php

namespace App\Http\Controllers\Companies;

use App\Claims\ClaimService;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Support\Domain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Finding an imported company profile and taking it over. */
class ClaimController extends Controller
{
    public function __construct(private ClaimService $claims) {}

    /** Unclaimed profiles matching a name or a website. */
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:120']])['q']);
        $domain = str_contains($q, '.') ? Domain::fromUrl($q) : null;
        $like = '%'.addcslashes($q, '%_\\').'%';

        $companies = Company::published()
            ->whereNull('claimed_at')
            ->where(fn ($query) => $domain
                ? $query->where('website_domain', $domain)->orWhere('name', 'ilike', $like)
                : $query->where('name', 'ilike', $like))
            ->orderBy('name')
            ->limit(10)
            ->get();

        return response()->json(['data' => $companies->map(fn (Company $c) => $this->summary($c))]);
    }

    /** Whether, and how, the current user can claim this profile. */
    public function show(Request $request, string $slug): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $company = Company::published()->where('slug', $slug)->firstOrFail();

        return response()->json(['data' => [
            'company' => $this->summary($company),
            'claimed' => $company->isClaimed(),
            'member' => $company->roleOf($user) !== null,
            'instant' => ! $company->isClaimed() && $this->claims->canClaimInstantly($user, $company),
            'pending' => $this->claims->pendingClaim($user, $company) !== null,
        ]]);
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $company = Company::published()->where('slug', $slug)->firstOrFail();

        if ($company->isClaimed()) {
            throw ValidationException::withMessages(['company' => __('api.claim_taken')]);
        }

        if ($this->claims->canClaimInstantly($user, $company)) {
            $this->claims->claimInstantly($user, $company);

            return response()->json(['data' => ['status' => 'approved', 'company_id' => $company->id]], 201);
        }

        $message = $request->validate(['message' => ['required', 'string', 'min:20', 'max:2000']])['message'];
        $this->claims->requestReview($user, $company, $message);

        return response()->json(['data' => ['status' => 'pending']], 202);
    }

    /** @return array<string, mixed> */
    private function summary(Company $company): array
    {
        return [
            'slug' => $company->slug,
            'name' => $company->name,
            'country' => $company->country,
            'city' => $company->city,
            'sector' => ['key' => $company->sector, 'label' => __("taxonomy.sectors.{$company->sector}")],
            'website_domain' => $company->website_domain,
        ];
    }
}
