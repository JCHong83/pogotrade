<?php

namespace App\Http\Controllers\Search;

use App\Http\Controllers\Controller;
use App\Http\Resources\Companies\DirectoryCompanyResource;
use App\Search\Ai\AiSearch;
use App\Search\Ai\AiSearchFailed;
use App\Search\Ai\AiSearchLimitReached;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

/** AI search (Pro): a description in plain words, answered with a list of companies. */
class AiSearchController extends Controller
{
    public function __invoke(Request $request, AiSearch $search): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:3', 'max:500']]);

        $company = $search->configured() ? $search->companyFor($request->user()) : null;
        if (! $company) {
            return response()->json(['message' => __('api.ai_search_unavailable'), 'reason' => 'plan'], 403);
        }

        try {
            $plan = $search->plan($data['q'], App::getLocale(), $company);
        } catch (AiSearchLimitReached) {
            return response()->json(['message' => __('api.ai_search_limit'), 'reason' => 'limit'], 429);
        } catch (AiSearchFailed) {
            return response()->json(['message' => __('api.ai_search_failed'), 'reason' => 'failed'], 503);
        }

        return response()->json([
            'data' => DirectoryCompanyResource::collection($search->run($plan))->resolve($request),
            'meta' => ['remaining' => $search->remaining($company)],
        ]);
    }
}
