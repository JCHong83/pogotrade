<?php

namespace App\Notifications;

use App\Enums\RemovalStatus;
use App\Models\RemovalRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/** Tells the requester whether the listing was removed. */
#[DeleteWhenMissingModels]
class RemovalDecided extends Notification implements ShouldQueue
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
        $kind = $this->request->status === RemovalStatus::Removed ? 'removed' : 'rejected';

        return (new MailMessage)
            ->subject(__("api.removal_{$kind}_subject", $vars))
            ->line(__("api.removal_{$kind}_line", $vars));
    }
}
