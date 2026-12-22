<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\OpenApi\DataResponse;
use App\OpenApi\ErrorResponse;
use App\Services\DashboardService;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboard) {}

    #[OA\Get(
        path: '/v1/dashboard/summary',
        operationId: 'getDashboardSummary',
        summary: 'Ringkasan hari ini',
        description: 'Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Dashboard'],
        responses: [
            new DataResponse('DashboardSummary', 'Ringkasan'),
            new ErrorResponse(401),
            new ErrorResponse(403),
        ],
    )]
    public function summary(): JsonResponse
    {
        return ApiResponse::ok($this->dashboard->summary());
    }

    #[OA\Get(
        path: '/v1/dashboard/sales',
        operationId: 'getSales',
        summary: 'Penjualan per hari',
        description: 'Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Dashboard'],
        parameters: [
            new OA\Parameter(name: 'days', in: 'query', description: 'Jumlah hari terakhir', required: false, schema: new OA\Schema(type: 'integer', default: 7, minimum: 1, maximum: 90)),
        ],
        responses: [
            new DataResponse('DailySales', 'Penjualan per hari', list: true),
            new ErrorResponse(401),
            new ErrorResponse(403),
        ],
    )]
    public function sales(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->dashboard->sales((int) $request->query('days', 7)));
    }

    #[OA\Get(
        path: '/v1/dashboard/top-menus',
        operationId: 'getTopMenus',
        summary: 'Menu terlaris',
        description: 'Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Dashboard'],
        parameters: [
            new OA\Parameter(name: 'days', in: 'query', description: 'Jumlah hari terakhir', required: false, schema: new OA\Schema(type: 'integer', default: 7, minimum: 1, maximum: 90)),
            new OA\Parameter(name: 'limit', in: 'query', description: 'Jumlah menu', required: false, schema: new OA\Schema(type: 'integer', default: 5, minimum: 1, maximum: 20)),
        ],
        responses: [
            new DataResponse('TopMenu', 'Menu terlaris', list: true),
            new ErrorResponse(401),
            new ErrorResponse(403),
        ],
    )]
    public function topMenus(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->dashboard->topMenus(
            (int) $request->query('days', 7),
            max(1, min((int) $request->query('limit', 5), 20)),
        ));
    }

    #[OA\Get(
        path: '/v1/reports/daily',
        operationId: 'getDailyReport',
        summary: 'Laporan harian',
        description: 'Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Reports'],
        parameters: [
            new OA\Parameter(name: 'date', in: 'query', description: 'YYYY-MM-DD, bawaan hari ini', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [
            new DataResponse('DailyReport', 'Laporan harian'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(422),
        ],
    )]
    public function daily(Request $request): JsonResponse
    {
        $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);
        $date = $request->query('date') ? CarbonImmutable::parse($request->query('date')) : CarbonImmutable::today();

        return ApiResponse::ok($this->dashboard->daily($date));
    }
}
