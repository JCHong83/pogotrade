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
 * the recipient accepts) a conversation.
 *
 * @property ConversationStatus $status
 * @property ContactPurpose $purpose
 * @property ?CarbonInterface $last_message_at
 * @property ?int $last_message_id
 * @property ?int $initiator_read_id
 * @property ?int $recipient_read_id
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
        $readMarker = 'CASE WHEN initiator_company_id = ? THEN initiator_read_id ELSE recipient_read_id END';

        return [
            'unread' => static::involving($company->id)->where('status', ConversationStatus::Open)
                ->whereNotNull('last_message_id')
                ->whereRaw("COALESCE({$readMarker}, 0) < last_message_id", [$company->id])
                ->count(),
            'requests' => static::where('recipient_company_id', $company->id)->where('status', ConversationStatus::Pending)->count(),
        ];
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

    public function isUnreadFor(Company $company): bool
    {
        if (! $this->last_message_id) {
            return false;
        }
        $read = $company->id === $this->initiator_company_id ? $this->initiator_read_id : $this->recipient_read_id;

        return $read === null || $read < $this->last_message_id;
    }

    public function markReadFor(Company $company): void
    {
        $column = $company->id === $this->initiator_company_id ? 'initiator_read_id' : 'recipient_read_id';
        $this->forceFill([$column => $this->last_message_id])->saveQuietly();
    }
}
