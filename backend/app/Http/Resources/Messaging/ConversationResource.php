<?php

namespace App\Http\Resources\Messaging;

use App\Enums\ConversationStatus;
use App\Messaging\ChatPresenter;
use App\Models\ChatRoom;
use App\Models\Company;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A thread with its rooms (not their messages: each room loads its own, in
 * pages), seen from one company's side.
 *
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    /** @param  array<string, mixed>  $translation  ChatTranslation::stateFor() */
    public function __construct(Conversation $conversation, private Company $side, private bool $canAnswer, private array $translation)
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
            'rooms' => $this->rooms->map(fn (ChatRoom $room) => ChatPresenter::room(
                $room->setRelation('conversation', $this->resource),
                $this->side,
                $room->getRelation('lastMessage'),
            ))->all(),
            'translation' => $this->translation,
            'created_at' => $this->created_at,
        ];
    }
}
