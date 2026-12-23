<?php

namespace App\Notifications;

use App\Models\RemovalRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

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
            ->line(__('api.removal_received_next'));
    }
}
