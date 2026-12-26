<?php

namespace App\Events;

use App\Messaging\ChatPresenter;
use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new chat message, pushed with its content to everyone who has the
 * conversation open. Sent at once, not queued: chat should feel instant.
 * A payload too big for one WebSocket frame goes without the message, and
 * the browser fetches it.
 */
class ChatMessageSent implements ShouldBroadcastNow
{
    use Dispatchable;

    /** Reverb's default frame limit is 10 KB: stay well under it. */
    public const MAX_PAYLOAD_BYTES = 8000;

    public function __construct(public Message $message) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("conversation.{$this->message->conversation_id}")];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        $this->message->loadMissing(['user', 'attachments', 'translations']);
        $payload = ChatPresenter::message($this->message);

        return strlen((string) json_encode($payload)) <= self::MAX_PAYLOAD_BYTES
            ? ['message' => $payload]
            : ['message_id' => $this->message->id, 'room_id' => $this->message->chat_room_id];
    }
}
