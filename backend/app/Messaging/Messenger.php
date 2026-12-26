<?php

namespace App\Messaging;

use App\Enums\ConversationStatus;
use App\Events\ChatMessageSent;
use App\Events\ChatRoomUpdated;
use App\Events\ConversationUpdated;
use App\Jobs\TranslateChatMessage;
use App\Models\ChatRoom;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\ConversationMail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Writing to threads and their rooms, answering requests, and telling the other side. */
class Messenger
{
    public function __construct(private ChatTranslation $translation) {}

    /**
     * @param  array{purpose: string, subject: string, message: string}  $data
     * @param  list<UploadedFile>  $files
     */
    public function request(User $user, Company $from, Company $to, array $data, array $files): Conversation
    {
        $conversation = DB::transaction(function () use ($user, $from, $to, $data, $files) {
            $conversation = new Conversation(['purpose' => $data['purpose'], 'subject' => $data['subject']]);
            $conversation->initiator()->associate($from);
            $conversation->recipient()->associate($to);
            $conversation->initiatorUser()->associate($user);
            $conversation->save();

            // The request's subject names the first room.
            $room = $this->newRoom($conversation, $user, $data['subject']);
            $this->write($room, $user, $from, $data['message'], $files);

            return $conversation;
        });

        Notification::send($to->managers(), new ConversationMail($conversation, ConversationMail::REQUEST, $from->id));
        ConversationUpdated::dispatch($conversation);

        return $conversation;
    }

    /** @param  list<UploadedFile>  $files */
    public function send(ChatRoom $room, User $user, Company $from, ?string $body, array $files): Message
    {
        $conversation = $room->conversation;
        $other = $conversation->otherSide($from);
        // Email only when the other side had read everything: one email per unread streak.
        $notify = ! $conversation->isUnreadFor($other);

        $message = DB::transaction(fn () => $this->write($room, $user, $from, $body, $files));

        ChatMessageSent::dispatch($message);
        if ($message->body !== null && $this->translation->active($room)) {
            TranslateChatMessage::dispatch($message);
        }
        if ($notify) {
            Notification::send($other->members()->get(), new ConversationMail($conversation, ConversationMail::MESSAGE, $from->id));
        }
        ConversationUpdated::dispatch($conversation);

        return $message;
    }

    /** Open a titled room in a conversation (both companies can). */
    public function openRoom(Conversation $conversation, User $user, string $title): ChatRoom
    {
        if ($conversation->rooms()->count() >= config('messaging.max_rooms')) {
            throw ValidationException::withMessages(['title' => __('api.chat_too_many_rooms', ['max' => config('messaging.max_rooms')])]);
        }

        $room = $this->newRoom($conversation, $user, $title);
        ChatRoomUpdated::dispatch($room);

        return $room;
    }

    public function renameRoom(ChatRoom $room, string $title): void
    {
        $room->update(['title' => $title]);
        ChatRoomUpdated::dispatch($room);
    }

    /** Switch the translator on or off; it can only be switched on while both companies have it. */
    public function setTranslation(ChatRoom $room, bool $enabled): void
    {
        if ($enabled && ! $this->translation->available($room->conversation)) {
            throw ValidationException::withMessages(['translation' => __('api.chat_translation_unavailable')]);
        }

        $room->forceFill(['translation_enabled' => $enabled])->save();
        ChatRoomUpdated::dispatch($room);
    }

    public function answer(Conversation $conversation, User $user, bool $accept): void
    {
        $conversation->forceFill([
            'status' => $accept ? ConversationStatus::Open : ConversationStatus::Declined,
            'responded_by' => $user->id,
            'responded_at' => now(),
        ])->save();

        if ($conversation->initiatorUser) {
            $conversation->initiatorUser->notify(new ConversationMail(
                $conversation,
                $accept ? ConversationMail::ACCEPTED : ConversationMail::DECLINED,
                $conversation->recipient_company_id,
            ));
        }
        ConversationUpdated::dispatch($conversation);
    }

    private function newRoom(Conversation $conversation, User $user, string $title): ChatRoom
    {
        $room = new ChatRoom(['title' => $title]);
        $room->conversation()->associate($conversation);
        $room->forceFill(['created_by' => $user->id, 'translation_enabled' => false])->save();

        return $room;
    }

    /** @param  list<UploadedFile>  $files */
    private function write(ChatRoom $room, User $user, Company $from, ?string $body, array $files): Message
    {
        $conversation = $room->conversation;
        $message = new Message(['body' => $body !== null && trim($body) !== '' ? trim($body) : null]);
        $message->conversation()->associate($conversation);
        $message->room()->associate($room);
        $message->company()->associate($from);
        $message->user()->associate($user);
        $message->save();

        $disk = Storage::disk(config('messaging.disk'));
        foreach ($files as $file) {
            $path = $disk->putFile("conversations/{$conversation->id}", $file);
            if ($path === false) {
                throw new \RuntimeException('Could not store the attachment.');
            }
            $message->attachments()->create([
                'path' => $path,
                'name' => Str::limit($file->getClientOriginalName(), 200, ''),
                'mime' => (string) $file->getMimeType(),
                'size' => (int) $file->getSize(),
            ]);
        }

        $latest = ['last_message_at' => $message->created_at, 'last_message_id' => $message->id];
        $conversation->forceFill($latest)->save();
        $room->forceFill($latest)->save();
        // Your own message is read on your side.
        $room->markReadFor($from);

        return $message;
    }
}
