<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A titled room in a conversation between two companies ("Order #1042",
 * "Samples"), with its own messages and read markers per side.
 *
 * @property int $conversation_id
 * @property string $title
 * @property bool $translation_enabled
 * @property ?int $last_message_id
 * @property ?CarbonInterface $last_message_at
 * @property ?int $initiator_read_id
 * @property ?int $recipient_read_id
 */
class ChatRoom extends Model
{
    protected $fillable = ['title'];

    protected function casts(): array
    {
        return [
            'translation_enabled' => 'boolean',
            'last_message_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** @return HasOne<Message, $this> */
    public function lastMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    private function readColumn(Company $side): string
    {
        return $side->id === $this->conversation->initiator_company_id ? 'initiator_read_id' : 'recipient_read_id';
    }

    public function isUnreadFor(Company $side): bool
    {
        if (! $this->last_message_id) {
            return false;
        }
        $read = $this->getAttribute($this->readColumn($side));

        return $read === null || $read < $this->last_message_id;
    }

    public function markReadFor(Company $side): void
    {
        $this->forceFill([$this->readColumn($side) => $this->last_message_id])->saveQuietly();
    }
}
