<?php

namespace App\Moderation;

use App\Companies\CompanyRemover;
use App\Enums\RemovalStatus;
use App\Models\Company;
use App\Models\ImportSuppression;
use App\Models\RemovalRequest;
use App\Models\User;
use App\Notifications\RemovalDecided;
use App\Notifications\RemovalReceived;
use Illuminate\Support\Facades\DB;

/** Requests to take down unclaimed listings: received from the public, decided by the team. */
class Removals
{
    public function __construct(private CompanyRemover $remover) {}

    /** @param  array{name: string, email: string, relationship: string, reason: string}  $data */
    public function request(Company $company, array $data, string $locale): RemovalRequest
    {
        $request = new RemovalRequest([...$data, 'locale' => $locale, 'company_name' => $company->name]);
        $request->status = RemovalStatus::Unconfirmed;
        $request->company()->associate($company);
        $request->save();

        // Only someone who can read that inbox gets the request into the queue: nobody
        // can file one in someone else's name, and our replies reach the requester.
        $request->notify(new RemovalReceived($request));

        return $request;
    }

    /** The requester opened the link in the email: the request goes to the team's queue. */
    public function confirm(RemovalRequest $request): void
    {
        if ($request->status === RemovalStatus::Unconfirmed) {
            $request->forceFill(['status' => RemovalStatus::Pending])->save();
        }
    }

    /**
     * Remove the listing for good and keep imports from bringing it back.
     *
     * @return bool false when the company was claimed meanwhile: its team now
     *              controls the profile, so nothing is removed or decided
     */
    public function approve(RemovalRequest $request, User $admin): bool
    {
        $company = $request->company;
        if ($company?->isClaimed()) {
            return false;
        }

        DB::transaction(function () use ($request, $admin, $company) {
            if ($company) {
                ImportSuppression::forCompany($company, 'removal_request');
                $this->remover->delete($company);
            }
            // Other requests for the same listing are settled with it.
            RemovalRequest::where('company_id', $request->company_id)->whereKeyNot($request->id)
                ->where('status', RemovalStatus::Pending)->get()
                ->each(fn (RemovalRequest $other) => $this->decide($other, RemovalStatus::Removed, $admin));
            $this->decide($request, RemovalStatus::Removed, $admin);
        });

        return true;
    }

    public function reject(RemovalRequest $request, User $admin): void
    {
        $this->decide($request, RemovalStatus::Rejected, $admin);
    }

    private function decide(RemovalRequest $request, RemovalStatus $status, User $admin): void
    {
        $request->forceFill(['status' => $status, 'reviewed_by' => $admin->id, 'reviewed_at' => now()])->save();
        $request->notify(new RemovalDecided($request));
    }
}
