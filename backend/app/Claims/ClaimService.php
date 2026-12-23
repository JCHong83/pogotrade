<?php

namespace App\Claims;

use App\Enums\ClaimMethod;
use App\Enums\ClaimStatus;
use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\User;
use App\Notifications\ClaimDecided;
use App\Support\Domain;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Taking over an imported company profile. A claimant whose verified email is
 * on the company's own domain gets it at once; anyone else sends a request
 * the platform team reviews.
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

    public function requestReview(User $user, Company $company, string $message): CompanyClaim
    {
        if ($this->pendingClaim($user, $company)) {
            throw ValidationException::withMessages(['company' => __('api.claim_pending')]);
        }

        $open = CompanyClaim::where('user_id', $user->id)->where('status', ClaimStatus::Pending)->count();
        if ($open >= config('claims.max_pending_per_user')) {
            throw ValidationException::withMessages(['company' => __('api.claim_too_many')]);
        }

        $claim = new CompanyClaim(['method' => ClaimMethod::Review, 'status' => ClaimStatus::Pending, 'message' => $message]);
        $claim->company()->associate($company);
        $claim->user()->associate($user);
        $claim->save();

        return $claim;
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
