<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\Product;
use App\Plans\Plan;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only when the company it acts on has a plan with
 * the feature, e.g. `plan.feature:translation`. Otherwise answers 402 with
 * `upgrade: true`, so the frontend can point to the plans.
 */
class EnsurePlanFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $model = $request->route('company') ?? $request->route('product');
        $company = $model instanceof Product ? $model->company : $model;

        if ($company instanceof Company && ! Plan::for($company)->allows($feature)) {
            return response()->json(['message' => __('api.plan_required'), 'upgrade' => true], 402);
        }

        return $next($request);
    }
}
