<?php

namespace App\Claims;

use App\Enums\ClaimMethod;
use App\Enums\ClaimStatus;
use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\User;
use App\Notifications\ClaimDecided;
use App\Notifications\ClaimEmailVerification;
use App\Support\Domain;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Taking over an imported company profile. A claimant whose verified email is
 * on the company's own domain gets it at once; anyone else sends a request
 * the platform team reviews: with an optional company email the team can
 * send a confirmation link to, or, for companies without their own domain,
 * with a registry extract and an identity document.
 */
class ClaimService
{
    public function canClaimInstantly(User $user, Company $company): bool
    {
        $email = Domain::fromEmail($user->email);
        if (! $user->hasVerifiedEmail() || ! $email || Domain::isShared($email)) {
            return false;
        }

        foreach ($company->ownDomains() as $domain) {
            if (Domain::within($email, $domain)) {
                return true;
            }
        }

        return false;
    }

    private function ensureCanRequest(User $user, Company $company): void
    {
        if ($this->pendingClaim($user, $company)) {
            throw ValidationException::withMessages(['company' => __('api.claim_pending')]);
        }

        $open = CompanyClaim::where('user_id', $user->id)->where('status', ClaimStatus::Pending)->count();
        if ($open >= config('claims.max_pending_per_user')) {
            throw ValidationException::withMessages(['company' => __('api.claim_too_many')]);
        }
    }

    public function pendingClaim(User $user, Company $company): ?CompanyClaim
    {
        return $company->claims()->where('user_id', $user->id)->where('status', ClaimStatus::Pending)->first();
    }

    public function claimInstantly(User $user, Company $company): CompanyClaim
    {
        $claim = new CompanyClaim(['method' => ClaimMethod::EmailDomain, 'status' => ClaimStatus::Pending]);
        $claim->company()->associate($company);
        $claim->user()->associate($user);

        return $this->approve($claim, notify: false);
    }

    /**
     * A request the team reviews. With a company email, the team can also send
     * that address a link that approves the claim once opened.
     *
     * @param  array{first_name: string, last_name: string, message: string, company_email?: ?string}  $details
     */
    public function requestReview(User $user, Company $company, array $details): CompanyClaim
    {
        $this->ensureCanRequest($user, $company);

        $claim = new CompanyClaim([...$details, 'method' => ClaimMethod::Review, 'status' => ClaimStatus::Pending]);
        $claim->company()->associate($company);
        $claim->user()->associate($user);
        $claim->save();

        return $claim;
    }

    /**
     * For companies without their own domain: a registry extract (with VAT and
     * registration numbers) and an identity document, checked by the team.
     *
     * @param  array{first_name: string, last_name: string, message: string, vat_number: string, registration_number: string}  $details
     */
    public function requestWithDocuments(User $user, Company $company, array $details, UploadedFile $registration, UploadedFile $identity): CompanyClaim
    {
        $this->ensureCanRequest($user, $company);

        $claim = new CompanyClaim([...$details, 'method' => ClaimMethod::Documents, 'status' => ClaimStatus::Pending]);
        $claim->company()->associate($company);
        $claim->user()->associate($user);
        $claim->save();

        $disk = CompanyClaim::disk();
        try {
            $paths = [
                'registration_document' => $disk->putFile("claims/{$claim->id}", $registration),
                'id_document' => $disk->putFile("claims/{$claim->id}", $identity),
            ];
            if (in_array(false, $paths, true)) {
                throw new \RuntimeException('Could not store the claim documents.');
            }
            $claim->forceFill($paths)->save();
        } catch (\Throwable $e) {
            $disk->deleteDirectory("claims/{$claim->id}");
            $claim->delete();
            throw $e;
        }

        return $claim;
    }

    /** Emails the claimant's company address a link that approves the claim (sent again if called again). */
    public function sendCompanyEmailVerification(CompanyClaim $claim): void
    {
        if ($claim->status !== ClaimStatus::Pending || ! $claim->company_email) {
            throw ValidationException::withMessages(['claim' => 'Only pending claims with a company email can be verified this way.']);
        }

        $claim->forceFill(['company_email_sent_at' => now()])->save();
        Notification::route('mail', $claim->company_email)
            ->notify((new ClaimEmailVerification($claim))->locale($claim->user->locale));
    }

    /**
     * Someone opened the link sent to the company email: the claimant becomes the owner.
     * Opening it again after that is harmless.
     */
    public function confirmCompanyEmail(CompanyClaim $claim): CompanyClaim
    {
        if ($claim->status === ClaimStatus::Approved && $claim->company_email_verified_at) {
            return $claim;
        }
        if ($claim->status !== ClaimStatus::Pending || ! $claim->company_email_sent_at) {
            throw ValidationException::withMessages(['claim' => __('api.claim_email_link_invalid')]);
        }

        $claim->forceFill(['company_email_verified_at' => now()])->save();

        return $this->approve($claim);
    }

    /** Make the claimant the owner. Other open requests for the company are declined. */
    public function approve(CompanyClaim $claim, ?User $reviewer = null, bool $notify = true): CompanyClaim
    {
        $declined = DB::transaction(function () use ($claim, $reviewer) {
            // Locked, so two claims can't both win.
            $company = Company::lockForUpdate()->findOrFail($claim->company_id);
            if ($company->isClaimed()) {
                throw ValidationException::withMessages(['company' => __('api.claim_taken')]);
            }

            $company->members()->syncWithoutDetaching([$claim->user_id => ['role' => CompanyRole::Owner->value]]);
            $company->claimed_at = now();
            $company->save();

            $this->decide($claim, ClaimStatus::Approved, $reviewer);

            $others = $company->claims()->where('status', ClaimStatus::Pending)->whereKeyNot($claim->getKey())->get();
            foreach ($others as $other) {
                $this->decide($other, ClaimStatus::Rejected, $reviewer);
            }

            return $others;
        });

        foreach ($declined as $other) {
            $other->user->notify(new ClaimDecided($other));
        }
        if ($notify) {
            $claim->user->notify(new ClaimDecided($claim));
        }

        return $claim;
    }

    public function reject(CompanyClaim $claim, ?User $reviewer = null): CompanyClaim
    {
        $this->decide($claim, ClaimStatus::Rejected, $reviewer);
        $claim->user->notify(new ClaimDecided($claim));

        return $claim;
    }

    private function decide(CompanyClaim $claim, ClaimStatus $status, ?User $reviewer): void
    {
        $claim->status = $status;
        $claim->reviewed_at = now();
        $claim->reviewed_by = $reviewer?->id;
        $claim->save();
    }
}
