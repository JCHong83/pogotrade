<?php

namespace App\Notifications;

use App\Models\CompanyInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/** Invites someone (with or without an account) to join a company's team. */
#[DeleteWhenMissingModels]
class TeamInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public CompanyInvitation $invitation) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $vars = [
            'inviter' => $this->invitation->inviter->name ?? 'Pogo Trade',
            'company' => $this->invitation->company->name,
            'role' => __('api.team_role_'.$this->invitation->role->value),
            'email' => $this->invitation->email,
            'days' => config('plans.invitation_days'),
        ];
        $link = rtrim((string) config('app.frontend_url'), '/')."/{$this->locale}/onboarding";

        return (new MailMessage)
            ->subject(__('api.invitation_subject', $vars))
            ->line(__('api.invitation_line', $vars))
            ->line(__('api.invitation_account', $vars))
            ->action(__('api.invitation_action'), $link);
    }
}
