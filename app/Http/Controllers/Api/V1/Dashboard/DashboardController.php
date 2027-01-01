<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\DashboardService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Summarise the actor's assigned tasks and projects in one response.
     */
    public function __invoke(Request $request, DashboardService $dashboard): JsonResponse
    {
        return ApiResponse::success(
            data: $dashboard->summary($request->user()),
            message: 'Dashboard summary retrieved successfully.'
        );
    }
}
