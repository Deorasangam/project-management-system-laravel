<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly DashboardService $dashboardService
    ) {}

    /**
     * Return role-scoped dashboard statistics and project completion percentages.
     */
    public function index(Request $request): JsonResponse
    {
        $stats = $this->dashboardService->getStatistics($request->user());

        return $this->successResponse($stats, 'Dashboard statistics retrieved successfully.');
    }
}
