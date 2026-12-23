<?php

namespace App\Notifications;

use App\Models\Company;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/** Tells a company's owners about its subscription, in their language. */
#[DeleteWhenMissingModels]
class BillingMail extends Notification implements ShouldQueue
{
    use Queueable;

    public const ACTIVATED = 'activated';

    public const PAYMENT_FAILED = 'payment_failed';

    public const ENDED = 'ended';

    /** @param  string  $kind  one of the constants above */
    public function __construct(public Company $company, public string $kind) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $vars = ['company' => $this->company->name];
        $link = rtrim((string) config('app.frontend_url'), '/')."/{$notifiable->locale}/manage/companies/{$this->company->id}/billing";

        return (new MailMessage)
            ->subject(__("api.billing_{$this->kind}_subject", $vars))
            ->line(__("api.billing_{$this->kind}_line", $vars))
            ->action(__("api.billing_{$this->kind}_action"), $link);
    }
}
