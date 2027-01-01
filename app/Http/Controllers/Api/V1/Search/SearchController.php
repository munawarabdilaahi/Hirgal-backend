<?php

namespace App\Http\Controllers\Api\V1\Search;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Search\SearchRequest;
use App\Services\Search\SearchService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class SearchController extends Controller
{
    /**
     * Search tasks, projects and people the actor may open.
     */
    public function __invoke(SearchRequest $request, SearchService $search): JsonResponse
    {
        return ApiResponse::success(
            data: $search->search($request->user(), $request->validated('q')),
            message: 'Search results retrieved successfully.'
        );
    }
}
