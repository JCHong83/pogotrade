<?php

namespace App\Http\Controllers\Companies;

use App\Claims\ClaimService;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\User;
use App\Support\Domain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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

        $details = $request->validate([
            ...$this->claimantRules(),
            'company_email' => ['nullable', 'email:rfc', 'max:255'],
        ]);
        $this->claims->requestReview($user, $company, $details);

        return response()->json(['data' => ['status' => 'pending']], 202);
    }

    /** For companies without their own domain: a registry extract and an identity document. */
    public function storeWithDocuments(Request $request, string $slug): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $company = Company::published()->where('slug', $slug)->firstOrFail();

        if ($company->isClaimed()) {
            throw ValidationException::withMessages(['company' => __('api.claim_taken')]);
        }

        $file = ['required', 'file', 'mimes:'.implode(',', config('claims.documents.mimes')), 'max:'.config('claims.documents.max_kb')];
        $details = $request->validate([
            ...$this->claimantRules(),
            'vat_number' => ['required', 'string', 'min:4', 'max:32'],
            'registration_number' => ['required', 'string', 'min:2', 'max:64'],
            'registration_document' => $file,
            'id_document' => $file,
        ]);

        $this->claims->requestWithDocuments(
            $user,
            $company,
            Arr::only($details, ['first_name', 'last_name', 'message', 'vat_number', 'registration_number']),
            $request->file('registration_document'),
            $request->file('id_document'),
        );

        return response()->json(['data' => ['status' => 'pending']], 202);
    }

    /** From the link the team sent to the claimant's company email (signed, so it needs no account). */
    public function confirmEmail(Request $request, CompanyClaim $claim): JsonResponse
    {
        abort_unless(
            $claim->company_email && hash_equals(sha1($claim->company_email), (string) $request->query('hash')),
            403,
        );

        $this->claims->confirmCompanyEmail($claim);

        return response()->json(['message' => __('api.claim_email_confirmed', ['company' => $claim->company->name])]);
    }

    /** @return array<string, list<string>> */
    private function claimantRules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            // The role at the company, and how the team can check it.
            'message' => ['required', 'string', 'min:20', 'max:2000'],
        ];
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
