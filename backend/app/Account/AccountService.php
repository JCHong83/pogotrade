<?php

namespace App\Account;

use App\Companies\CompanyRemover;
use App\Enums\CompanyOrigin;
use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\CompanyInvitation;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\RemovalRequest;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A person's own data (GDPR Art. 15 and 20, PIPA Art. 35): a copy of it, and
 * deleting the account. Companies outlive their members, so a company is
 * never left without an owner: a sole owner with teammates hands over
 * ownership first; a company with no one else in it goes with the account
 * (imported listings go back to unclaimed instead).
 */
class AccountService
{
    public function __construct(private CompanyRemover $remover) {}

    /** @return array<string, mixed> everything stored about the user, as JSON-ready data */
    public function export(User $user): array
    {
        $user->load(['companies']);

        return [
            'exported_at' => now()->toIso8601String(),
            // What Art. 15(1) GDPR asks for besides the data itself.
            'about' => [
                'controller' => config('app.name'),
                'purposes' => 'Your account, the companies you belong to and their messages: to provide the service. Sessions: to keep you signed in securely.',
                'recipients' => 'The teams of the companies you write to see your name and your messages. Service providers process data on our behalf: see the privacy policy.',
                'retention' => 'Until you delete your account; see the privacy policy for messages, requests and reports.',
                'source' => 'You, and the companies you belong to.',
                'rights' => 'You can correct your data in your account settings, delete your account there, and object or complain as the privacy policy explains.',
                'privacy_policy' => rtrim((string) config('app.frontend_url'), '/')."/{$user->locale}/privacy",
            ],
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => Carbon::make($user->email_verified_at)?->toIso8601String(),
                'language' => $user->locale,
                'platform_role' => $user->role->value,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'companies' => $user->companies->map(fn (Company $c) => [
                'name' => $c->name,
                'slug' => $c->slug,
                'role' => $c->getRelationValue('pivot')->getAttribute('role'),
                'joined_at' => Carbon::make($c->getRelationValue('pivot')->getAttribute('created_at'))?->toIso8601String(),
            ])->all(),
            'messages_written' => Message::where('user_id', $user->id)->with(['company:id,name', 'attachments:id,message_id,name'])
                ->orderBy('id')->get()->map(fn (Message $m) => [
                    'conversation_id' => $m->conversation_id,
                    'as_company' => $m->company?->name,
                    'body' => $m->body,
                    'attachments' => $m->attachments->pluck('name')->all(),
                    'sent_at' => $m->created_at?->toIso8601String(),
                ])->all(),
            'company_claims' => CompanyClaim::where('user_id', $user->id)->with('company:id,name')->get()
                ->map(fn (CompanyClaim $c) => [
                    'company' => $c->company?->name,
                    'method' => $c->method->value,
                    'status' => $c->status->value,
                    'first_name' => $c->first_name,
                    'last_name' => $c->last_name,
                    'role' => $c->message,
                    'company_email' => $c->company_email,
                    'company_email_confirmed_at' => $c->company_email_verified_at?->toIso8601String(),
                    'vat_number' => $c->vat_number,
                    'registration_number' => $c->registration_number,
                    // The files themselves are not copied here: they are deleted 30 days after the decision.
                    'documents_sent' => $c->hasDocuments(),
                    'requested_at' => $c->created_at?->toIso8601String(),
                ])->all(),
            'invitations_received' => CompanyInvitation::where('email', $user->email)->with('company:id,name')->get()
                ->map(fn (CompanyInvitation $i) => [
                    'company' => $i->company?->name,
                    'role' => $i->role->value,
                    'expires_at' => $i->expires_at->toIso8601String(),
                ])->all(),
            'reports_filed' => Report::where('reporter_user_id', $user->id)->with('reported:id,name')->get()
                ->map(fn (Report $r) => [
                    'reported_company' => $r->reported?->name,
                    'reason' => $r->reason->value,
                    'details' => $r->details,
                    'status' => $r->status->value,
                    'reported_at' => $r->created_at?->toIso8601String(),
                ])->all(),
            'contact_requests_started' => Conversation::where('initiator_user_id', $user->id)->with(['initiator:id,name', 'recipient:id,name'])
                ->orderBy('id')->get()->map(fn (Conversation $c) => [
                    'conversation_id' => $c->id,
                    'from_company' => $c->initiator?->name,
                    'to_company' => $c->recipient?->name,
                    'purpose' => $c->purpose->value,
                    'subject' => $c->subject,
                    'status' => $c->status->value,
                    'sent_at' => $c->created_at?->toIso8601String(),
                ])->all(),
            'invitations_sent' => CompanyInvitation::where('invited_by', $user->id)->with('company:id,name')->get()
                ->map(fn (CompanyInvitation $i) => [
                    'company' => $i->company?->name,
                    'email' => $i->email,
                    'role' => $i->role->value,
                    'expires_at' => $i->expires_at->toIso8601String(),
                ])->all(),
            'removal_requests' => RemovalRequest::whereRaw('lower(email) = ?', [mb_strtolower($user->email)])->get()
                ->map(fn (RemovalRequest $r) => [
                    'company' => $r->company_name,
                    'name' => $r->name,
                    'relationship' => $r->relationship,
                    'reason' => $r->reason,
                    'status' => $r->status->value,
                    'sent_at' => $r->created_at?->toIso8601String(),
                ])->all(),
            'sessions' => $this->sessions($user),
        ];
    }

    /** @return list<array<string, mixed>> sign-in sessions with their IP address and browser */
    private function sessions(User $user): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        return DB::table((string) config('session.table'))->where('user_id', $user->id)->orderByDesc('last_activity')->get()
            ->map(fn (object $s) => [
                'ip_address' => $s->ip_address,
                'browser' => $s->user_agent,
                'last_activity' => Carbon::createFromTimestamp($s->last_activity)->toIso8601String(),
            ])->values()->all();
    }

    /**
     * What deleting the account would do to the user's companies.
     *
     * @return array{blocking: list<Company>, deleted: list<Company>, released: list<Company>}
     */
    public function preview(User $user): array
    {
        $result = ['blocking' => [], 'deleted' => [], 'released' => []];

        $owned = $user->companies()->wherePivot('role', CompanyRole::Owner->value)->withCount('members')->get();
        foreach ($owned as $company) {
            $owners = $company->members()->wherePivot('role', CompanyRole::Owner->value)->count();
            if ($owners > 1) {
                continue; // another owner keeps it
            }
            if ($company->members_count > 1) {
                $result['blocking'][] = $company; // hand over ownership first
            } elseif ($company->origin === CompanyOrigin::Imported) {
                $result['released'][] = $company;
            } else {
                $result['deleted'][] = $company;
            }
        }

        return $result;
    }

    /** Deletes the account; call only when preview() has nothing blocking. */
    public function delete(User $user): void
    {
        $preview = $this->preview($user);
        abort_if($preview['blocking'] !== [], 409, __('api.account_owner_blocking'));

        foreach ($preview['deleted'] as $company) {
            $this->remover->delete($company);
        }
        // A released listing has no one left to pay for Pro or to cancel it.
        foreach ($preview['released'] as $company) {
            $this->remover->cancelSubscription($company);
        }

        DB::transaction(function () use ($user, $preview) {
            foreach ($preview['released'] as $company) {
                // Back to an unclaimed listing: the public data stays, the claim and its perks go.
                // The Stripe customer goes too, so whoever claims it next starts their own billing
                // and doesn't see the previous owner's invoices and payment method.
                $company->forceFill([
                    'claimed_at' => null, 'verified_at' => null, 'verified_by' => null,
                    'stripe_id' => null, 'pm_type' => null, 'pm_last_four' => null, 'trial_ends_at' => null,
                ])->save();
                $company->invitations()->delete();
            }

            CompanyInvitation::where('email', $user->email)->delete();
            CompanyClaim::deleteFilesOf(CompanyClaim::where('user_id', $user->id));
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            // Failed jobs that mention the user are pruned after 30 days (routes/console.php).
            $user->delete(); // memberships and claims go with it; messages stay with their companies
        });
    }
}
