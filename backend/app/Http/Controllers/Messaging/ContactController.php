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
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Getting in touch with a company from its public profile. */
class ContactController extends Controller
{
    /**
     * Contact details, revealed on request rather than printed in the page, so
     * they aren't harvested by crawlers. Email and phone are for everyone:
     * unclaimed profiles show what was found publicly, claimed companies
     * choose. The street address and the people in charge are for members of
     * Pro companies (and the company's own members); others learn only that
     * they exist ("locked").
     */
    public function details(Request $request, string $slug): JsonResponse
    {
        $company = Company::published()->where('slug', $slug)->firstOrFail();
        $public = $company->showsContactDetails() && ($company->email || $company->phone);
        abort_unless($public || $company->hasProContactDetails(), 404);

        /** @var User|null $user */
        $user = $request->user('sanctum');
        $full = Plan::memberAllows($user, 'contact_people')
            || ($user && $user->companies()->whereKey($company->id)->exists());

        return response()->json(['data' => [
            'email' => $public ? $company->email : null,
            'phone' => $public ? $company->phone : null,
            'address' => $full && $company->showsAddress() ? $company->address : null,
            'city' => $full && $company->showsAddress() ? $company->city : null,
            'contacts' => $full ? $company->contactPeople() : [],
            'locked' => ! $full && $company->hasProContactDetails(),
        ]])->header('Cache-Control', 'private, no-store');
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

        // Also when writing as another of the user's companies: they'd be on both sides of the thread.
        if ($from->id === $to->id || $user->companies()->whereKey($to->id)->exists()) {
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
        // The id lets the contact page link to the thread that's already there.
        $alreadyActive = fn (Conversation $existing) => throw ValidationException::withMessages([
            'from_company_id' => __('api.contact_existing'),
            'conversation_id' => (string) $existing->id,
        ]);
        if ($existing = Conversation::activeBetween($from->id, $to->id)) {
            $alreadyActive($existing);
        }
        $limit = Plan::for($from)->limit('daily_requests');
        if ($limit !== null && $from->contactRequestsSentToday() >= $limit) {
            $fail('contact_daily_limit');
        }
        // Per person too, so creating more companies doesn't multiply the limit.
        $sentByUser = Conversation::where('initiator_user_id', $user->id)->where('created_at', '>=', now()->subDay())->count();
        if ($sentByUser >= (int) config('plans.max_daily_requests_per_user')) {
            $fail('contact_user_daily_limit');
        }

        try {
            $conversation = $messenger->request($user, $from, $to, $data, $request->file('attachments', []));
        } catch (UniqueConstraintViolationException $e) {
            // Sent at the same moment as another request between the two (see the one-active-per-pair index).
            $alreadyActive(Conversation::activeBetween($from->id, $to->id) ?? throw $e);
        }

        return response()->json(['data' => ['id' => $conversation->id, 'status' => ConversationStatus::Pending]], 201);
    }
}
