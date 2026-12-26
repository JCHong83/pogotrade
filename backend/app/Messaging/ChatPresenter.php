<?php

namespace App\Messaging;

use App\Models\ChatRoom;
use App\Models\Company;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\MessageTranslation;
use Illuminate\Support\Str;

/** The JSON shapes of rooms and messages, for the API and for live events alike. */
class ChatPresenter
{
    /**
     * A message. `mine` is worked out by the browser from company_id, so the same
     * payload serves both sides of a live event.
     *
     * @return array<string, mixed>
     */
    public static function message(Message $message, ?string $locale = null): array
    {
        $translation = $locale
            ? $message->translations->first(fn (MessageTranslation $t) => $t->locale === $locale)
            : null;

        return [
            'id' => $message->id,
            'room_id' => $message->chat_room_id,
            'company_id' => $message->company_id,
            'author' => $message->user?->name,
            'body' => $message->body,
            'source_locale' => $message->source_locale,
            'translation' => $translation ? ['locale' => $translation->locale, 'body' => $translation->body] : null,
            'attachments' => $message->attachments->map(fn (MessageAttachment $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'size' => $a->size,
                'mime' => $a->mime,
            ])->all(),
            'at' => $message->created_at?->toIso8601String(),
        ];
    }

    /**
     * A room. Without a side (live events), the read state is left out.
     *
     * @return array<string, mixed>
     */
    public static function room(ChatRoom $room, ?Company $side = null, ?Message $last = null): array
    {
        return [
            'id' => $room->id,
            'title' => $room->title,
            'translation_enabled' => $room->translation_enabled,
            'last_message_at' => $room->last_message_at?->toIso8601String(),
            'last_message' => $last ? [
                'excerpt' => Str::limit((string) $last->body, 80) ?: null,
                'company_id' => $last->company_id,
            ] : null,
            ...($side ? ['unread' => $room->isUnreadFor($side)] : []),
        ];
    }
}
