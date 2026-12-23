<?php

namespace App\Events;

use App\Models\Conversation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something changed in a thread (new request, message, answer). Both companies'
 * open inboxes refresh; the payload carries only the id, the data is fetched
 * through the API with the usual permission checks.
 */
class ConversationUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public int $conversationId;

    /** @var list<int> */
    private array $companyIds;

    public function __construct(Conversation $conversation)
    {
        $this->conversationId = $conversation->id;
        $this->companyIds = [$conversation->initiator_company_id, $conversation->recipient_company_id];
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel("company.{$id}"), $this->companyIds);
    }

    public function broadcastAs(): string
    {
        return 'conversation.updated';
    }

    /** @return array<string, int> */
    public function broadcastWith(): array
    {
        return ['conversation_id' => $this->conversationId];
    }
}
