<?php

namespace App\Models;

use App\Enums\ContactPurpose;
use App\Enums\ConversationStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A thread between two companies: the initiator's contact request, then (once
 * the recipient accepts) a chat with titled rooms. The first room is named
 * after the request's subject.
 *
 * @property ConversationStatus $status
 * @property ContactPurpose $purpose
 * @property ?CarbonInterface $last_message_at
 * @property ?int $last_message_id
 */
class Conversation extends Model
{
    protected $fillable = ['purpose', 'subject'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'status' => ConversationStatus::class,
            'purpose' => ContactPurpose::class,
            'responded_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function initiator(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'initiator_company_id');
    }

    /** @return BelongsTo<Company, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'recipient_company_id');
    }

    /** @return BelongsTo<User, $this> */
    public function initiatorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiator_user_id');
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    /** @return HasMany<ChatRoom, $this> */
    public function rooms(): HasMany
    {
        return $this->hasMany(ChatRoom::class)->orderBy('id');
    }

    /** @return HasOne<Message, $this> */
    public function lastMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /**
     * Threads a company takes part in.
     *
     * @param  Builder<Conversation>  $query
     * @return Builder<Conversation>
     */
    public function scopeInvolving(Builder $query, int $companyId): Builder
    {
        return $query->where(fn ($q) => $q->where('initiator_company_id', $companyId)->orWhere('recipient_company_id', $companyId));
    }

    /** Active threads between two companies, in either direction. */
    public static function activeBetween(int $a, int $b): ?self
    {
        return static::whereIn('status', [ConversationStatus::Pending, ConversationStatus::Open])
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('initiator_company_id', $a)->where('recipient_company_id', $b))
                ->orWhere(fn ($q) => $q->where('initiator_company_id', $b)->where('recipient_company_id', $a)))
            ->first();
    }

    /**
     * Unread conversations and open requests of a company.
     *
     * @return array{unread: int, requests: int}
     */
    public static function countsFor(Company $company): array
    {
        // Counted in the database: the badge asks often, and a busy company has many threads.
        return [
            'unread' => static::involving($company->id)->where('status', ConversationStatus::Open)
                ->whereExists(fn ($q) => self::unreadRooms($q, $company->id))
                ->count(),
            'requests' => static::where('recipient_company_id', $company->id)->where('status', ConversationStatus::Pending)->count(),
        ];
    }

    /**
     * Rooms of the outer conversation with messages the company hasn't read.
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    private static function unreadRooms($query, int $companyId): void
    {
        $query->selectRaw('1')->from('chat_rooms')
            ->whereColumn('chat_rooms.conversation_id', 'conversations.id')
            ->whereNotNull('chat_rooms.last_message_id')
            ->whereRaw(
                'COALESCE(CASE WHEN conversations.initiator_company_id = ? THEN chat_rooms.initiator_read_id ELSE chat_rooms.recipient_read_id END, 0) < chat_rooms.last_message_id',
                [$companyId],
            );
    }

    /** The side a user writes as: the company of theirs taking part, or null. */
    public function sideOf(User $user): ?Company
    {
        $ids = $user->companies()->pluck('companies.id')->all();

        return match (true) {
            in_array($this->initiator_company_id, $ids, true) => $this->initiator,
            in_array($this->recipient_company_id, $ids, true) => $this->recipient,
            default => null,
        };
    }

    public function otherSide(Company $company): Company
    {
        return $company->id === $this->initiator_company_id ? $this->recipient : $this->initiator;
    }

    /** Whether any room has messages the company hasn't read. */
    public function isUnreadFor(Company $company): bool
    {
        return $this->rooms->contains(fn (ChatRoom $room) => $room->setRelation('conversation', $this)->isUnreadFor($company));
    }
}
