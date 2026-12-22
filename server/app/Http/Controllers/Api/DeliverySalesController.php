<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\OpenApi\DataResponse;
use App\OpenApi\ErrorResponse;
use App\Services\DeliverySalesService;
use App\Support\ApiResponse;
use App\Support\Status;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

class DeliverySalesController extends Controller
{
    public function __construct(private readonly DeliverySalesService $sales) {}

    #[OA\Post(
        path: '/v1/reports/delivery/import',
        operationId: 'importDeliverySales',
        summary: 'Impor CSV penjualan platform',
        description: 'Header CSV: order_id,date,gross,deductions. Maksimal 100 transaksi. Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Reports'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['provider', 'csv'],
            properties: [
                new OA\Property(property: 'provider', type: 'string', enum: ['GOFOOD', 'GRABFOOD', 'SHOPEEFOOD']),
                new OA\Property(property: 'csv', type: 'string', maxLength: 50000, example: "order_id,date,gross,deductions\nGF-001,2026-12-22,50000,10000"),
            ],
        )),
        responses: [
            new DataResponse('ImportResult', 'Hasil impor'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(409, 'Pesanan sudah tercatat dengan data berbeda'),
            new ErrorResponse(422),
        ],
    )]
    public function import(Request $request): JsonResponse
    {
        $input = $request->validate([
            'provider' => ['required', Rule::in(Status::PLATFORMS)],
            'csv' => 'required|string|max:50000',
        ]);

        return ApiResponse::ok($this->sales->import($input['provider'], $input['csv'], $this->auth($request)->userId));
    }
}
