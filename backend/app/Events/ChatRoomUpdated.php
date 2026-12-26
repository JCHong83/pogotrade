<?php

namespace App\Events;

use App\Messaging\ChatPresenter;
use App\Models\ChatRoom;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** A room was opened, renamed, or had its translator switched on or off. */
class ChatRoomUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public ChatRoom $room) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("conversation.{$this->room->conversation_id}")];
    }

    public function broadcastAs(): string
    {
        return 'room.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['room' => ChatPresenter::room($this->room)];
    }
}
