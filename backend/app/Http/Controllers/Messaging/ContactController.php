<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\ContactPurpose;
use App\Enums\ConversationStatus;
use App\Http\Controllers\Controller;
use App\Messaging\Messenger;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use App\Plans\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Getting in touch with a company from its public profile. */
class ContactController extends Controller
{
    /**
     * Email and phone, revealed on request rather than printed in the page, so
     * they aren't harvested by crawlers. Unclaimed profiles always show what
     * was found publicly; claimed companies choose.
     */
    public function details(string $slug): JsonResponse
    {
        $company = Company::published()->where('slug', $slug)->firstOrFail();
        abort_unless($company->showsContactDetails(), 404);

        return response()->json(['data' => [
            'email' => $company->email,
            'phone' => $company->phone,
        ]]);
    }

    /** What the contact page needs: the user's companies that can write, and an existing thread. */
    public function show(Request $request, string $slug): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $to = Company::published()->where('slug', $slug)->firstOrFail();
        $companies = $user->companies()->whereKeyNot($to->id)->orderBy('name')->get();

        return response()->json(['data' => [
            'company' => ['slug' => $to->slug, 'name' => $to->name, 'claimed' => $to->isClaimed()],
            'member' => $user->companies()->whereKey($to->id)->exists(),
            'from' => $companies->map(fn (Company $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'published' => $c->isPublished(),
                'suspended' => $c->isSuspended(),
                'existing' => Conversation::activeBetween($c->id, $to->id)?->id,
            ])->all(),
        ]]);
    }

    public function store(Request $request, string $slug, Messenger $messenger): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $to = Company::published()->where('slug', $slug)->firstOrFail();

        $data = $request->validate([
            'from_company_id' => ['required', 'integer'],
            'purpose' => ['required', Rule::enum(ContactPurpose::class)],
            'subject' => ['required', 'string', 'min:3', 'max:150'],
            'message' => ['required', 'string', 'min:20', 'max:5000'],
            ...MessagingRules::attachments(),
        ]);

        $from = $user->companies()->whereKey($data['from_company_id'])->first();
        if (! $from) {
            throw ValidationException::withMessages(['from_company_id' => __('validation.exists', ['attribute' => 'company'])]);
        }

        $fail = fn (string $key) => throw ValidationException::withMessages(['from_company_id' => __("api.{$key}")]);

        if ($from->id === $to->id) {
            $fail('contact_own_company');
        }
        // Unclaimed profiles have no one to answer: their public email and phone are shown instead.
        if (! $to->isClaimed()) {
            $fail('contact_unclaimed');
        }
        if ($from->isSuspended()) {
            $fail('company_suspended');
        }
        // The recipient should be able to see who is writing.
        if (! $from->isPublished()) {
            $fail('contact_publish_first');
        }
        if ($existing = Conversation::activeBetween($from->id, $to->id)) {
            // The id lets the contact page link to the thread that's already there.
            throw ValidationException::withMessages([
                'from_company_id' => __('api.contact_existing'),
                'conversation_id' => (string) $existing->id,
            ]);
        }
        $limit = Plan::for($from)->limit('daily_requests');
        if ($limit !== null && $from->contactRequestsSentToday() >= $limit) {
            $fail('contact_daily_limit');
        }

        $conversation = $messenger->request($user, $from, $to, $data, $request->file('attachments', []));

        return response()->json(['data' => ['id' => $conversation->id, 'status' => ConversationStatus::Pending]], 201);
    }
}
