<?php

namespace App\Notifications;

use App\Enums\ClaimStatus;
use App\Models\CompanyClaim;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/** Tells a claimant whether their request for a company profile was approved. */
#[DeleteWhenMissingModels]
class ClaimDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public CompanyClaim $claim) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $company = $this->claim->company->name;
        $frontend = rtrim((string) config('app.frontend_url'), '/');

        if ($this->claim->status === ClaimStatus::Approved) {
            return (new MailMessage)
                ->subject(__('api.claim_approved_subject', ['company' => $company]))
                ->line(__('api.claim_approved_line', ['company' => $company]))
                ->action(__('api.claim_approved_action'), "{$frontend}/{$notifiable->locale}/manage/companies/{$this->claim->company_id}");
        }

        return (new MailMessage)
            ->subject(__('api.claim_rejected_subject', ['company' => $company]))
            ->line(__('api.claim_rejected_line', ['company' => $company]));
    }
}
