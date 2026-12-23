<?php

namespace App\Http\Resources\Messaging;

use App\Models\Company;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * A thread in a company's inbox list, seen from that company's side.
 *
 * @mixin Conversation
 */
class ConversationSummaryResource extends JsonResource
{
    public function __construct(Conversation $conversation, private Company $side)
    {
        parent::__construct($conversation);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $other = $this->resource->otherSide($this->side);
        $last = $this->lastMessage;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'purpose' => $this->purpose,
            'subject' => $this->subject,
            'incoming' => $this->recipient_company_id === $this->side->id,
            'company' => CompanyBadge::from($other),
            'last_message' => $last ? [
                'excerpt' => Str::limit((string) $last->body, 120),
                'mine' => $last->company_id === $this->side->id,
                'at' => $last->created_at,
            ] : null,
            'unread' => $this->resource->isUnreadFor($this->side),
            'created_at' => $this->created_at,
        ];
    }
}
