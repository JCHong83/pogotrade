<?php

namespace App\Events;

use App\Models\Message;
use App\Models\MessageTranslation;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** A translation of a chat message is ready (in one language). Too big for a frame: the browser fetches it. */
class ChatMessageTranslated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public Message $message, public MessageTranslation $translation) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("conversation.{$this->message->conversation_id}")];
    }

    public function broadcastAs(): string
    {
        return 'message.translated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        $payload = [
            'message_id' => $this->message->id,
            'room_id' => $this->message->chat_room_id,
            'locale' => $this->translation->locale,
            'source_locale' => $this->message->source_locale,
            'body' => $this->translation->body,
        ];
        if (strlen((string) json_encode($payload)) > ChatMessageSent::MAX_PAYLOAD_BYTES) {
            unset($payload['body']);
        }

        return $payload;
    }
}
