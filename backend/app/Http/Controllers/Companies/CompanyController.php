<?php

namespace App\Http\Controllers\Companies;

use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\CompanyRules;
use App\Http\Resources\Companies\EditableCompanyResource;
use App\Jobs\TranslateFields;
use App\Media\ImageStore;
use App\Models\Company;
use App\Models\User;
use App\Support\Domain;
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

        $company->fill(collect($data)->except(['locale', 'tagline', 'description', 'status'])->all());

        $toTranslate = isset($data['locale'])
            ? $company->writeTranslations($data['locale'], array_intersect_key($data, array_flip(['tagline', 'description'])))
            : [];

        if (isset($data['status'])) {
            $this->changeStatus($company, CompanyStatus::from($data['status']));
        }

        $company->save();

        if ($toTranslate) {
            TranslateFields::dispatch($company, $toTranslate);
        }

        return new EditableCompanyResource($company->fresh()?->load('products.images'));
    }

    /** Re-run machine translation for the profile and all products (e.g. after enabling DeepL). */
    public function translate(Company $company): Response
    {
        Gate::authorize('update', $company);

        TranslateFields::dispatch($company, $company->translatable);
        foreach ($company->products as $product) {
            TranslateFields::dispatch($product, $product->translatable);
        }

        return response()->noContent(202);
    }

    public function destroy(Company $company, ImageStore $images): Response
    {
        Gate::authorize('delete', $company);

        $images->delete($company->logo_path, 'logo');
        foreach ($company->products()->with('images')->get() as $product) {
            foreach ($product->images as $image) {
                $images->delete($image->path, 'product');
            }
        }

        $company->delete();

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
        // A public profile needs at least a description in the company's own language.
        if ($status === CompanyStatus::Published && ! $company->getTranslation('description', $company->source_locale, false)) {
            throw ValidationException::withMessages(['status' => __('api.publish_requires_description')]);
        }

        $company->status = $status;
        $company->published_at = $status === CompanyStatus::Published ? ($company->published_at ?? now()) : null;
    }
}
