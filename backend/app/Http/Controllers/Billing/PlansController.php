<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** The plans and their prices, for the public pricing page. */
class PlansController extends Controller
{
    public function __invoke(): JsonResponse
    {
        /** @var array<string, array{features: array<string, bool>, limits: array<string, int|null>, prices: array<string, array{amount: int}>}> $config */
        $config = config('plans.plans');
        $plans = [];
        foreach ($config as $key => $plan) {
            $prices = [];
            foreach ($plan['prices'] as $interval => $price) {
                $prices[$interval] = ['amount' => $price['amount']];
            }
            $plans[] = [
                'key' => $key,
                'features' => $plan['features'],
                'limits' => $plan['limits'],
                // Amounts only: Stripe price ids stay on the server.
                'prices' => (object) $prices,
            ];
        }

        return response()->json([
            'data' => $plans,
            'currency' => config('plans.currency'),
            'available' => BillingController::configured(),
        ]);
    }
}
