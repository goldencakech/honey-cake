<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboard) {}

    public function summary(): JsonResponse
    {
        return ApiResponse::ok($this->dashboard->summary());
    }

    public function sales(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->dashboard->sales((int) $request->query('days', 7)));
    }

    public function topMenus(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->dashboard->topMenus(
            (int) $request->query('days', 7),
            max(1, min((int) $request->query('limit', 5), 20)),
        ));
    }

    public function daily(Request $request): JsonResponse
    {
        $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);
        $date = $request->query('date') ? CarbonImmutable::parse($request->query('date')) : CarbonImmutable::today();

        return ApiResponse::ok($this->dashboard->daily($date));
    }
}
