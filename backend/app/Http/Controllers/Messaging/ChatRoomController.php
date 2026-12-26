<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\ConversationStatus;
use App\Http\Controllers\Controller;
use App\Messaging\ChatPresenter;
use App\Messaging\Messenger;
use App\Models\ChatRoom;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The rooms of a conversation and their messages. */
class ChatRoomController extends Controller
{
    public function __construct(private Messenger $messenger) {}

    /**
     * A page of a room's messages, oldest first: the latest ones, or those before
     * a message id ("load older"). Reading the latest page marks the room read.
     */
    public function messages(Request $request, Conversation $conversation, ChatRoom $room): JsonResponse
    {
        [$user, $side] = $this->side($request, $conversation, $room);
        $before = $request->validate(['before' => ['nullable', 'integer']])['before'] ?? null;
        $size = (int) config('messaging.page_size');

        $page = $room->messages()
            ->with(['user', 'attachments', 'translations' => fn ($q) => $q->where('locale', $user->locale)])
            ->when($before, fn ($q) => $q->where('id', '<', $before))
            ->orderByDesc('id')
            ->limit($size + 1)
            ->get();

        if (! $before) {
            $room->markReadFor($side);
        }

        return response()->json([
            'data' => $page->take($size)->reverse()->values()->map(fn (Message $m) => ChatPresenter::message($m, $user->locale))->all(),
            'meta' => ['has_older' => $page->count() > $size],
        ]);
    }

    /** One message, for live events that were too big to carry it. */
    public function message(Request $request, Conversation $conversation, Message $message): JsonResponse
    {
        [$user] = ConversationController::sideFor($request, $conversation);
        abort_unless($message->conversation_id === $conversation->id, 404);
        $message->load(['user', 'attachments', 'translations' => fn ($q) => $q->where('locale', $user->locale)]);

        return response()->json(['data' => ChatPresenter::message($message, $user->locale)]);
    }

    public function store(Request $request, Conversation $conversation): JsonResponse
    {
        [$user, $side] = $this->writableSide($request, $conversation);
        $title = $request->validate(['title' => ['required', 'string', 'max:100']])['title'];

        $room = $this->messenger->openRoom($conversation, $user, trim($title));

        return response()->json(['data' => ChatPresenter::room($room->setRelation('conversation', $conversation), $side)], 201);
    }

    /** Rename the room, or switch its translator on or off. */
    public function update(Request $request, Conversation $conversation, ChatRoom $room): Response
    {
        $this->writableSide($request, $conversation, $room);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:100'],
            'translation' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['title'])) {
            $this->messenger->renameRoom($room, trim($data['title']));
        }
        if (array_key_exists('translation', $data)) {
            $this->messenger->setTranslation($room, (bool) $data['translation']);
        }

        return response()->noContent();
    }

    public function send(Request $request, Conversation $conversation, ChatRoom $room): JsonResponse
    {
        [$user, $side] = $this->writableSide($request, $conversation, $room);
        $data = $request->validate([
            'body' => ['required_without:attachments', 'nullable', 'string', 'max:5000'],
            ...MessagingRules::attachments(),
        ]);

        $message = $this->messenger->send($room, $user, $side, $data['body'] ?? null, $request->file('attachments', []));
        $message->load(['user', 'attachments', 'translations']);

        return response()->json(['data' => ChatPresenter::message($message)], 201);
    }

    /** A message arrived while the room was open: it's read. */
    public function read(Request $request, Conversation $conversation, ChatRoom $room): Response
    {
        [, $side] = $this->side($request, $conversation, $room);
        $room->markReadFor($side);

        return response()->noContent();
    }

    /** @return array{User, Company} */
    private function side(Request $request, Conversation $conversation, ?ChatRoom $room = null): array
    {
        abort_if($room && $room->conversation_id !== $conversation->id, 404);
        $room?->setRelation('conversation', $conversation);

        return ConversationController::sideFor($request, $conversation);
    }

    /**
     * Writing (messages, rooms) needs an accepted conversation and an active company.
     *
     * @return array{User, Company}
     */
    private function writableSide(Request $request, Conversation $conversation, ?ChatRoom $room = null): array
    {
        [$user, $side] = $this->side($request, $conversation, $room);
        abort_unless($conversation->status === ConversationStatus::Open, 422, __('api.contact_not_open'));
        abort_if($side->isSuspended(), 403, __('api.company_suspended'));

        return [$user, $side];
    }
}
