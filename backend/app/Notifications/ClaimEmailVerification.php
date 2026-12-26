<?php

namespace App\Notifications;

use App\Models\CompanyClaim;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\URL;

/**
 * Sent by the platform team to the company email a claimant gave: opening the
 * link proves the claimant can read that inbox, and approves the claim.
 */
#[DeleteWhenMissingModels]
class ClaimEmailVerification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public CompanyClaim $claim) {}

    /** @return list<string> */
    public function via(AnonymousNotifiable $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(AnonymousNotifiable $notifiable): MailMessage
    {
        $vars = ['company' => $this->claim->company->name, 'name' => $this->claim->claimantName() ?: $this->claim->user->name];

        return (new MailMessage)
            ->subject(__('api.claim_email_subject', $vars))
            ->line(__('api.claim_email_line', $vars))
            ->action(__('api.claim_email_action'), self::confirmationUrl($this->claim))
            ->line(__('api.claim_email_expires', ['days' => (int) config('claims.company_email_link_days')]))
            ->line(__('api.claim_email_not_you'));
    }

    /**
     * A page of the website that confirms through the signed API route. The
     * address is part of the signature, so the link only works for the email it was sent to.
     */
    public static function confirmationUrl(CompanyClaim $claim): string
    {
        $hash = sha1((string) $claim->company_email);
        $signed = URL::temporarySignedRoute(
            'claim.confirm-email',
            now()->addDays((int) config('claims.company_email_link_days')),
            ['claim' => $claim->id, 'hash' => $hash],
            absolute: false,
        );
        parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

        return rtrim((string) config('app.frontend_url'), '/').'/'.$claim->user->locale.'/confirm-claim-email?'.http_build_query([
            'id' => $claim->id,
            'hash' => $hash,
            'expires' => $query['expires'] ?? '',
            'signature' => $query['signature'] ?? '',
        ]);
    }
}
