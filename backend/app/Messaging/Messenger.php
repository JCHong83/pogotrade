<?php

namespace App\Messaging;

use App\Enums\ConversationStatus;
use App\Events\ConversationUpdated;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\ConversationMail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Writing to threads, answering requests, and telling the other side. */
class Messenger
{
    /**
     * @param  array{purpose: string, subject: string, message: string}  $data
     * @param  list<UploadedFile>  $files
     */
    public function request(User $user, Company $from, Company $to, array $data, array $files): Conversation
    {
        $conversation = DB::transaction(function () use ($user, $from, $to, $data, $files) {
            $conversation = new Conversation(['purpose' => $data['purpose'], 'subject' => $data['subject']]);
            $conversation->initiator()->associate($from);
            $conversation->recipient()->associate($to);
            $conversation->initiatorUser()->associate($user);
            $conversation->save();

            $this->write($conversation, $user, $from, $data['message'], $files);

            return $conversation;
        });

        Notification::send($to->managers(), new ConversationMail($conversation, ConversationMail::REQUEST, $from->id));
        ConversationUpdated::dispatch($conversation);

        return $conversation;
    }

    /** @param  list<UploadedFile>  $files */
    public function send(Conversation $conversation, User $user, Company $from, ?string $body, array $files): Message
    {
        $other = $conversation->otherSide($from);
        // Email only when the other side had read everything: one email per unread streak.
        $notify = ! $conversation->isUnreadFor($other);

        $message = DB::transaction(fn () => $this->write($conversation, $user, $from, $body, $files));

        if ($notify) {
            Notification::send($other->members()->get(), new ConversationMail($conversation, ConversationMail::MESSAGE, $from->id));
        }
        ConversationUpdated::dispatch($conversation);

        return $message;
    }

    public function answer(Conversation $conversation, User $user, bool $accept): void
    {
        $conversation->forceFill([
            'status' => $accept ? ConversationStatus::Open : ConversationStatus::Declined,
            'responded_by' => $user->id,
            'responded_at' => now(),
        ])->save();

        if ($conversation->initiatorUser) {
            $conversation->initiatorUser->notify(new ConversationMail(
                $conversation,
                $accept ? ConversationMail::ACCEPTED : ConversationMail::DECLINED,
                $conversation->recipient_company_id,
            ));
        }
        ConversationUpdated::dispatch($conversation);
    }

    /** @param  list<UploadedFile>  $files */
    private function write(Conversation $conversation, User $user, Company $from, ?string $body, array $files): Message
    {
        $message = new Message(['body' => $body !== null && trim($body) !== '' ? trim($body) : null]);
        $message->conversation()->associate($conversation);
        $message->company()->associate($from);
        $message->user()->associate($user);
        $message->save();

        $disk = Storage::disk(config('messaging.disk'));
        foreach ($files as $file) {
            $path = $disk->putFile("conversations/{$conversation->id}", $file);
            if ($path === false) {
                throw new \RuntimeException('Could not store the attachment.');
            }
            $message->attachments()->create([
                'path' => $path,
                'name' => Str::limit($file->getClientOriginalName(), 200, ''),
                'mime' => (string) $file->getMimeType(),
                'size' => (int) $file->getSize(),
            ]);
        }

        $conversation->forceFill(['last_message_at' => $message->created_at, 'last_message_id' => $message->id])->save();
        // Your own message is read on your side.
        $conversation->markReadFor($from);

        return $message;
    }
}
