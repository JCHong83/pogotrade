<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\ConversationStatus;
use App\Enums\ReportReason;
use App\Http\Controllers\Controller;
use App\Http\Resources\Messaging\ConversationResource;
use App\Http\Resources\Messaging\ConversationSummaryResource;
use App\Messaging\Messenger;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A company's inbox: requests, conversations and what it sent. */
class ConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $params = $request->validate([
            'company' => ['required', 'integer'],
            'box' => ['required', Rule::in(['messages', 'requests', 'sent'])],
        ]);
        $company = $user->companies()->findOrFail($params['company']);

        $query = Conversation::with(['initiator', 'recipient', 'lastMessage'])->latest('last_message_at');
        match ($params['box']) {
            'messages' => $query->involving($company->id)->where('status', ConversationStatus::Open),
            'requests' => $query->where('recipient_company_id', $company->id)->where('status', ConversationStatus::Pending),
            default => $query->where('initiator_company_id', $company->id)->whereIn('status', [ConversationStatus::Pending, ConversationStatus::Declined]), // sent
        };
        $page = $query->paginate(30);

        return response()->json([
            'data' => collect($page->items())->map(fn (Conversation $c) => (new ConversationSummaryResource($c, $company))->resolve($request))->all(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** Unread conversations and open requests per company, for the header badge and inbox tabs. */
    public function counts(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $counts = $user->companies()->get()->mapWithKeys(function (Company $company) {
            $open = Conversation::involving($company->id)->where('status', ConversationStatus::Open)->whereNotNull('last_message_id')->get();

            return [$company->id => [
                'unread' => $open->filter(fn (Conversation $c) => $c->isUnreadFor($company))->count(),
                'requests' => Conversation::where('recipient_company_id', $company->id)->where('status', ConversationStatus::Pending)->count(),
            ]];
        });

        return response()->json(['data' => $counts]);
    }

    public function show(Request $request, Conversation $conversation): ConversationResource
    {
        [$user, $side] = $this->side($request, $conversation);
        $conversation->load(['initiator', 'recipient', 'messages.user', 'messages.attachments']);
        $conversation->markReadFor($side);

        return new ConversationResource($conversation, $side, (bool) $side->roleOf($user)?->canEdit());
    }

    public function accept(Request $request, Conversation $conversation, Messenger $messenger): Response
    {
        $this->answer($request, $conversation, $messenger, true);

        return response()->noContent();
    }

    public function decline(Request $request, Conversation $conversation, Messenger $messenger): Response
    {
        $this->answer($request, $conversation, $messenger, false);

        return response()->noContent();
    }

    public function send(Request $request, Conversation $conversation, Messenger $messenger): Response
    {
        [$user, $side] = $this->side($request, $conversation);
        abort_unless($conversation->status === ConversationStatus::Open, 422, __('api.contact_not_open'));

        $data = $request->validate([
            'body' => ['required_without:attachments', 'nullable', 'string', 'max:5000'],
            ...MessagingRules::attachments(),
        ]);

        $messenger->send($conversation, $user, $side, $data['body'] ?? null, $request->file('attachments', []));

        return response()->noContent(201);
    }

    /** Report spam or abuse. Reporting a request also declines it. */
    public function report(Request $request, Conversation $conversation, Messenger $messenger): Response
    {
        [$user, $side] = $this->side($request, $conversation);
        $data = $request->validate([
            'reason' => ['required', Rule::enum(ReportReason::class)],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);

        $report = new Report($data);
        $report->conversation()->associate($conversation);
        $report->forceFill([
            'reporter_user_id' => $user->id,
            'reporter_company_id' => $side->id,
            'reported_company_id' => $conversation->otherSide($side)->id,
        ])->save();

        if ($conversation->status === ConversationStatus::Pending && $conversation->recipient_company_id === $side->id) {
            $messenger->answer($conversation, $user, false);
        }

        return response()->noContent(201);
    }

    /** Attachments are private: only the two companies can download them. */
    public function attachment(Request $request, Conversation $conversation, int $attachment): StreamedResponse
    {
        $this->side($request, $conversation);
        $file = $conversation->messages()->getQuery()
            ->join('message_attachments', 'message_attachments.message_id', '=', 'messages.id')
            ->where('message_attachments.id', $attachment)
            ->select('message_attachments.*')
            ->firstOrFail();

        return Storage::disk(config('messaging.disk'))->download($file->getAttribute('path'), $file->getAttribute('name'));
    }

    private function answer(Request $request, Conversation $conversation, Messenger $messenger, bool $accept): void
    {
        [$user, $side] = $this->side($request, $conversation);
        abort_unless(
            $side->id === $conversation->recipient_company_id
                && $conversation->status === ConversationStatus::Pending
                && $side->roleOf($user)?->canEdit(),
            403,
        );

        $messenger->answer($conversation, $user, $accept);
    }

    /** @return array{User, Company} the user and the company they act for in this thread */
    private function side(Request $request, Conversation $conversation): array
    {
        /** @var User $user */
        $user = $request->user();
        $side = $conversation->sideOf($user);
        abort_unless($side !== null, 404);

        return [$user, $side];
    }
}
