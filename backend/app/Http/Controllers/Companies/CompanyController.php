<?php

namespace App\Http\Controllers\Companies;

use App\Companies\CompanyRemover;
use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\CompanyRules;
use App\Http\Resources\Companies\EditableCompanyResource;
use App\Models\Company;
use App\Models\User;
use App\Support\Domain;
use App\Translation\AutoTranslate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Managing the companies the current user belongs to. */
class CompanyController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return EditableCompanyResource::collection($user->companies()->orderBy('name')->get());
    }

    public function store(Request $request): EditableCompanyResource|JsonResponse
    {
        $data = $request->validate([
            ...CompanyRules::details(creating: true),
            'source_locale' => ['required', Rule::in(config('app.supported_locales'))],
        ]);

        /** @var User $user */
        $user = $request->user();
        $max = (int) config('plans.max_companies_per_user');
        if ($user->companies()->count() >= $max) {
            throw ValidationException::withMessages(['name' => __('api.too_many_companies', ['max' => $max])]);
        }

        // Already listed from public sources: take that profile over instead of duplicating it.
        if ($existing = $this->unclaimedListing($data)) {
            return response()->json([
                'message' => __('api.company_already_listed'),
                'claim_slug' => $existing->slug,
            ], 409);
        }

        $company = DB::transaction(function () use ($data, $request) {
            $company = new Company($data);
            $company->claimed_at = now();
            $company->save();
            $company->members()->attach($request->user(), ['role' => CompanyRole::Owner->value]);

            return $company;
        });

        return new EditableCompanyResource($company->load('products.images'));
    }

    public function show(Company $company): EditableCompanyResource
    {
        Gate::authorize('manage', $company);

        return new EditableCompanyResource($company->load('products.images'));
    }

    public function update(Request $request, Company $company): EditableCompanyResource
    {
        Gate::authorize('update', $company);

        $data = $request->validate([
            ...CompanyRules::details(creating: false),
            ...CompanyRules::texts(),
            'status' => ['sometimes', Rule::enum(CompanyStatus::class)],
        ]);

        $company->fill(collect($data)->except(['locale', 'tagline', 'description', 'status', 'contacts'])->all());
        if (array_key_exists('contacts', $data)) {
            $company->contacts = self::contacts($data['contacts'] ?? []) ?: null;
        }

        $toTranslate = isset($data['locale'])
            ? $company->writeTranslations($data['locale'], array_intersect_key($data, array_flip(['tagline', 'description'])))
            : [];

        if (isset($data['status'])) {
            $this->changeStatus($company, CompanyStatus::from($data['status']));
        }

        $company->save();

        AutoTranslate::after($company, $toTranslate);

        return new EditableCompanyResource($company->fresh()?->load('products.images'));
    }

    /**
     * Contact people as stored: the four fields in a fixed order.
     *
     * @param  array<int, array<string, mixed>>  $contacts
     * @return list<array{name: string, role: ?string, email: ?string, phone: ?string}>
     */
    private static function contacts(array $contacts): array
    {
        return array_values(array_map(fn (array $c) => [
            'name' => (string) $c['name'],
            'role' => $c['role'] ?? null,
            'email' => $c['email'] ?? null,
            'phone' => $c['phone'] ?? null,
        ], $contacts));
    }

    /** Re-run machine translation for the profile and all products (Pro; see the plan.feature middleware). */
    public function translate(Company $company): Response
    {
        Gate::authorize('update', $company);

        AutoTranslate::everything($company);

        return response()->noContent(202);
    }

    public function destroy(Company $company, CompanyRemover $remover): Response
    {
        Gate::authorize('delete', $company);

        $remover->delete($company);

        return response()->noContent();
    }

    /** @param  array<string, mixed>  $data */
    private function unclaimedListing(array $data): ?Company
    {
        $domain = Domain::fromUrl($data['website'] ?? null);
        if (! $domain || Domain::isShared($domain)) {
            return null;
        }

        return Company::published()->whereNull('claimed_at')->where('website_domain', $domain)->first();
    }

    private function changeStatus(Company $company, CompanyStatus $status): void
    {
        if ($status === CompanyStatus::Published && $company->isSuspended()) {
            throw ValidationException::withMessages(['status' => __('api.company_suspended')]);
        }
        // A public profile needs at least a description in the company's own language.
        if ($status === CompanyStatus::Published && ! $company->getTranslation('description', $company->source_locale, false)) {
            throw ValidationException::withMessages(['status' => __('api.publish_requires_description')]);
        }

        $company->status = $status;
        $company->published_at = $status === CompanyStatus::Published ? ($company->published_at ?? now()) : null;
    }
}
