<?php

namespace App\Notifications;

use App\Models\RemovalRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\URL;

/** Confirms to the requester that a removal request arrived. */
#[DeleteWhenMissingModels]
class RemovalReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public RemovalRequest $request) {}

    /** @return list<string> */
    public function via(RemovalRequest $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(RemovalRequest $notifiable): MailMessage
    {
        $vars = ['company' => $this->request->company_name];

        return (new MailMessage)
            ->subject(__('api.removal_received_subject', $vars))
            ->line(__('api.removal_received_line', $vars))
            ->action(__('api.removal_confirm_action'), self::confirmationUrl($this->request))
            ->line(__('api.removal_received_next'))
            ->line(__('api.removal_not_you'));
    }

    /** A page of the website that confirms through the signed API route (as for email verification). */
    public static function confirmationUrl(RemovalRequest $request): string
    {
        $signed = URL::temporarySignedRoute('removal.confirm', now()->addDays(7), ['removalRequest' => $request->id], absolute: false);
        parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

        return rtrim((string) config('app.frontend_url'), '/')."/{$request->locale}/confirm-removal?".http_build_query([
            'id' => $request->id,
            'expires' => $query['expires'] ?? '',
            'signature' => $query['signature'] ?? '',
        ]);
    }
}
