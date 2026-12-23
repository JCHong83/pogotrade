<?php

namespace App\Http\Resources\Messaging;

use App\Enums\ConversationStatus;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A whole thread with its messages, seen from one company's side.
 *
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    public function __construct(Conversation $conversation, private Company $side, private bool $canAnswer)
    {
        parent::__construct($conversation);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $incoming = $this->recipient_company_id === $this->side->id;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'purpose' => $this->purpose,
            'subject' => $this->subject,
            'incoming' => $incoming,
            'side' => CompanyBadge::from($this->side),
            'company' => CompanyBadge::from($this->resource->otherSide($this->side)),
            'can_answer' => $incoming && $this->status === ConversationStatus::Pending && $this->canAnswer,
            'can_write' => $this->status === ConversationStatus::Open,
            'messages' => $this->messages->map(fn (Message $m) => [
                'id' => $m->id,
                'mine' => $m->company_id === $this->side->id,
                'author' => $m->user?->name,
                'body' => $m->body,
                'attachments' => $m->attachments->map(fn (MessageAttachment $a) => [
                    'id' => $a->id,
                    'name' => $a->name,
                    'size' => $a->size,
                    'mime' => $a->mime,
                ])->all(),
                'at' => $m->created_at,
            ])->all(),
            'created_at' => $this->created_at,
        ];
    }
}
