<?php

namespace App\Companies;

use App\Http\Controllers\Billing\BillingController;
use App\Media\ImageStore;
use App\Models\Company;
use App\Plans\Plan;

/**
 * Deletes a company for good: its Pro subscription is cancelled at Stripe
 * first (it would otherwise keep charging), then its images, then the
 * company with everything that belongs to it.
 */
class CompanyRemover
{
    public function __construct(private ImageStore $images) {}

    public function delete(Company $company): void
    {
        $subscription = $company->subscription(Plan::SUBSCRIPTION);
        if ($subscription && ! $subscription->ended() && BillingController::configured()) {
            $subscription->cancelNow();
        }

        $this->images->delete($company->logo_path, 'logo');
        foreach ($company->products()->with('images')->get() as $product) {
            foreach ($product->images as $image) {
                $this->images->delete($image->path, 'product');
            }
        }

        $company->delete();
    }
}
