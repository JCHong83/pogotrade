<?php

namespace App\Jobs;

use App\Events\ChatMessageTranslated;
use App\Messaging\ChatTranslation;
use App\Models\Message;
use App\Translation\Translator;
use App\Translation\UnsupportedLanguage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\Log;

/**
 * Translates a new chat message into the languages of both teams, as soon as
 * it's sent. Each translation is pushed to the room as it's ready.
 */
#[DeleteWhenMissingModels]
class TranslateChatMessage implements ShouldQueue
{
    use Queueable;

    // A late translation is of little use in a chat: one quick retry at most.
    public int $tries = 2;

    public int $backoff = 3;

    public function __construct(public Message $message) {}

    public function handle(Translator $translator, ChatTranslation $translation): void
    {
        $message = $this->message->load(['room.conversation.initiator', 'room.conversation.recipient', 'company', 'translations']);
        $room = $message->room;
        $text = trim((string) $message->body);
        if ($text === '' || ! $translation->active($room)) {
            return;
        }

        $writer = $message->company;
        $characters = mb_strlen($text);
        $source = $message->source_locale;
        $done = $message->translations->pluck('locale')->all();

        foreach ($translation->targetLocales($room->conversation, $writer) as $locale) {
            if ($locale === $source || in_array($locale, $done, true)) {
                continue;
            }
            if ($translation->remaining($writer) < $characters) {
                Log::info('Chat translation skipped: monthly allowance used up', ['company' => $writer->id]);

                return;
            }

            try {
                $result = $translator->translateDetecting($text, $locale);
            } catch (UnsupportedLanguage $e) {
                Log::warning('Chat translation skipped a language', ['locale' => $locale, 'error' => $e->getMessage()]);

                continue;
            }
            if ($result === null) {
                return; // service unavailable
            }
            $translation->record($writer, $characters);

            if ($source === null && $result['source'] !== null) {
                $source = $result['source'];
                $message->forceFill(['source_locale' => $source])->saveQuietly();
            }
            // Already in this language: the call found that out, nothing to show.
            if ($locale === $source) {
                continue;
            }

            $saved = $message->translations()->create(['locale' => $locale, 'body' => $result['text']]);
            ChatMessageTranslated::dispatch($message, $saved);
        }
    }
}
