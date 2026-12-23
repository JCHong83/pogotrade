<?php

namespace App\Http\Controllers\Companies;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\RemovalRequest;
use App\Moderation\Removals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;

/** The public "remove this listing" form, for unclaimed (imported) profiles. */
class RemovalRequestController extends Controller
{
    public function store(Request $request, string $slug, Removals $removals): JsonResponse
    {
        $company = Company::published()->where('slug', $slug)->firstOrFail();
        // A claimed company's team controls its profile: they can unpublish or delete it.
        abort_if($company->isClaimed(), 422, __('api.removal_claimed'));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'relationship' => ['required', Rule::in(RemovalRequest::RELATIONSHIPS)],
            'reason' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        $removals->request($company, $data, App::getLocale());

        return response()->json(['message' => __('api.removal_sent')], 201);
    }

    /** From the link in the confirmation email (signed, so it needs no account). */
    public function confirm(RemovalRequest $removalRequest, Removals $removals): JsonResponse
    {
        $removals->confirm($removalRequest);

        return response()->json(['message' => __('api.removal_confirmed')]);
    }
}
