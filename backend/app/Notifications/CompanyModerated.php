<?php

namespace App\Notifications;

use App\Models\Company;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/** Tells a company's owners what the platform team decided: verified, suspended or reinstated. */
#[DeleteWhenMissingModels]
class CompanyModerated extends Notification implements ShouldQueue
{
    use Queueable;

    public const VERIFIED = 'verified';

    public const SUSPENDED = 'suspended';

    public const REINSTATED = 'reinstated';

    /** @param  string  $kind  one of the constants above */
    public function __construct(public Company $company, public string $kind, public ?string $reason = null) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $vars = ['company' => $this->company->name];
        $link = rtrim((string) config('app.frontend_url'), '/')."/{$notifiable->locale}/manage/companies/{$this->company->id}";

        $mail = (new MailMessage)
            ->subject(__("api.moderation_{$this->kind}_subject", $vars))
            ->line(__("api.moderation_{$this->kind}_line", $vars));

        if ($this->kind === self::SUSPENDED) {
            // The reason is written by the team (in English), quoted as it is.
            return $mail->line(__('api.moderation_reason', ['reason' => $this->reason]))
                ->line(__('api.moderation_suspended_reply'));
        }

        return $mail->action(__('api.moderation_action'), $link);
    }
}
