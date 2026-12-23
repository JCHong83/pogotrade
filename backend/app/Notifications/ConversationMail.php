<?php

namespace App\Notifications;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Emails about a thread, in the recipient's language: a new contact request,
 * the answer to one, or a new message.
 */
#[DeleteWhenMissingModels]
class ConversationMail extends Notification implements ShouldQueue
{
    use Queueable;

    public const REQUEST = 'request';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    public const MESSAGE = 'message';

    /** @param  string  $kind  one of the constants above */
    public function __construct(public Conversation $conversation, public string $kind, public int $fromCompanyId) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $from = $this->fromCompanyId === $this->conversation->initiator_company_id
            ? $this->conversation->initiator
            : $this->conversation->recipient;
        $vars = ['company' => $from->name, 'subject' => $this->conversation->subject];
        $link = rtrim((string) config('app.frontend_url'), '/')."/{$notifiable->locale}/inbox/{$this->conversation->id}";

        $mail = (new MailMessage)
            ->subject(__("api.mail_{$this->kind}_subject", $vars))
            ->line(__("api.mail_{$this->kind}_line", $vars));

        return $this->kind === self::DECLINED ? $mail : $mail->action(__("api.mail_{$this->kind}_action"), $link);
    }
}
