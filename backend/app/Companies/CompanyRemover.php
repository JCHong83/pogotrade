<?php

namespace App\Companies;

use App\Http\Controllers\Billing\BillingController;
use App\Media\ImageStore;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\Conversation;
use App\Plans\Plan;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes a company for good: its Pro subscription is cancelled at Stripe
 * first (it would otherwise keep charging), then its images, then the
 * company with everything that belongs to it. Its conversations go with it
 * (on both sides), so their attachment files are deleted too, as are the
 * documents sent with claims for it.
 */
class CompanyRemover
{
    public function __construct(private ImageStore $images) {}

    public function delete(Company $company): void
    {
        $this->cancelSubscription($company);

        $this->images->delete($company->logo_path, 'logo');
        foreach ($company->products()->with('images')->get() as $product) {
            foreach ($product->images as $image) {
                $this->images->delete($image->path, 'product');
            }
        }

        $conversations = Conversation::involving($company->id)->pluck('id');
        CompanyClaim::deleteFilesOf(CompanyClaim::where('company_id', $company->id));

        $company->delete();

        $disk = Storage::disk(config('messaging.disk'));
        foreach ($conversations as $id) {
            $disk->deleteDirectory("conversations/{$id}");
        }
    }

    /** Ends a running subscription at once, e.g. when no one is left to pay for or manage it. */
    public function cancelSubscription(Company $company): void
    {
        $subscription = $company->subscription(Plan::SUBSCRIPTION);
        if ($subscription && ! $subscription->ended() && BillingController::configured()) {
            $subscription->cancelNow();
        }
    }
}
