<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    /**
     * System health check endpoint.
     */
    public function __invoke(): JsonResponse
    {
        try {
            DB::connection()->getPdo();
            $healthy = true;
        } catch (Throwable $e) {
            report($e);
            $healthy = false;
        }

        return ApiResponse::success(
            data: ['status' => $healthy ? 'healthy' : 'degraded'],
            message: $healthy ? 'System is healthy' : 'System is degraded',
            status: $healthy ? 200 : 503
        );
    }
}
