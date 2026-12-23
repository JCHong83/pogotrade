<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the owner of an account that its email address or password changed, so
 * a change they didn't make doesn't go unnoticed. The email notice goes to the
 * old address.
 */
class AccountSecurityNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param 'email_changed'|'password_changed' $kind */
    public function __construct(public string $kind, public ?string $newEmail = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $frontend = rtrim((string) config('app.frontend_url'), '/');

        return (new MailMessage)
            ->subject(__("api.{$this->kind}_subject"))
            ->line(__("api.{$this->kind}_line", ['email' => self::mask((string) $this->newEmail)]))
            ->line(__('api.not_you_line'))
            ->action(__('api.reset_password_action'), "{$frontend}/".app()->getLocale().'/forgot-password');
    }

    /** j***@example.com: enough to recognise, not to read off a stolen mailbox. */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
