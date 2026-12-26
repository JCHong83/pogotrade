<?php

namespace App\Messaging;

use App\Models\ChatRoom;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use App\Plans\Plan;
use Illuminate\Support\Facades\DB;

/**
 * The translator in chat rooms: a Pro feature that works only when both
 * companies have it. Once switched on in a room, every new message is
 * translated into the languages of both teams' members (their account
 * language), within the writing company's monthly character allowance.
 */
class ChatTranslation
{
    /** Whether a translation service is configured at all. */
    public function configured(): bool
    {
        return in_array(config('services.translation.driver'), ['deepl', 'fake'], true);
    }

    public function companyHasPlan(Company $company): bool
    {
        return Plan::for($company)->allows('chat_translation');
    }

    /** Both companies are on a plan with the translator, and the service is configured. */
    public function available(Conversation $conversation): bool
    {
        return $this->configured()
            && $this->companyHasPlan($conversation->initiator)
            && $this->companyHasPlan($conversation->recipient);
    }

    /** Switched on in the room, and still available (a company may have downgraded since). */
    public function active(ChatRoom $room): bool
    {
        return $room->translation_enabled && $this->available($room->conversation);
    }

    /**
     * The account languages of both teams, the other side's first (a message is
     * most likely written in its own team's language, so translating for the
     * other side first finds the source language without a wasted call).
     *
     * @return list<string>
     */
    public function targetLocales(Conversation $conversation, Company $writer): array
    {
        $other = $conversation->otherSide($writer);

        $locales = fn (Company $company) => $company->members()->pluck('users.locale')->all();

        return array_values(array_unique([...$locales($other), ...$locales($writer)]));
    }

    public function remaining(Company $company): int
    {
        $limit = (int) Plan::for($company)->limit('chat_translation_characters');
        $used = (int) DB::table('chat_translation_usage')
            ->where('company_id', $company->id)->where('month', now()->format('Y-m'))
            ->value('characters');

        return max(0, $limit - $used);
    }

    public function record(Company $company, int $characters): void
    {
        DB::table('chat_translation_usage')->upsert(
            [['company_id' => $company->id, 'month' => now()->format('Y-m'), 'characters' => $characters]],
            ['company_id', 'month'],
            ['characters' => DB::raw('chat_translation_usage.characters + excluded.characters')],
        );
    }

    /**
     * What the room screen shows about the translator, for one side.
     *
     * @return array{available: bool, own_plan: bool, limit_reached: bool, locale: string}
     */
    public function stateFor(Conversation $conversation, Company $side, User $viewer): array
    {
        return [
            'available' => $this->available($conversation),
            'own_plan' => $this->companyHasPlan($side),
            'limit_reached' => $this->companyHasPlan($side) && $this->remaining($side) === 0,
            'locale' => $viewer->locale,
        ];
    }
}
