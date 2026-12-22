<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CashierOrderRequest;
use App\OpenApi\DataResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\PathId;
use App\Services\CashierOrderService;
use App\Support\ApiResponse;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class CashierOrderController extends Controller
{
    public function __construct(private readonly CashierOrderService $cashierOrders) {}

    /** Kasir membuat pesanan bungkus atau pesanan aplikasi online (tanpa meja). */
    #[OA\Post(
        path: '/v1/cashier/orders',
        operationId: 'createCashierOrder',
        summary: 'Buat pesanan bungkus atau aplikasi online',
        description: 'platform dan externalOrderId wajib untuk ONLINE dan tidak boleh diisi untuk TAKEAWAY. Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Cashier'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['type', 'items'],
            properties: [
                new OA\Property(property: 'type', type: 'string', enum: ['TAKEAWAY', 'ONLINE'], example: 'TAKEAWAY'),
                new OA\Property(property: 'customerName', type: 'string', maxLength: 60, nullable: true),
                new OA\Property(property: 'platform', type: 'string', enum: ['GOFOOD', 'GRABFOOD', 'SHOPEEFOOD'], nullable: true),
                new OA\Property(property: 'externalOrderId', type: 'string', maxLength: 120, nullable: true),
                new OA\Property(property: 'commission', type: 'integer', minimum: 0, nullable: true, description: 'Hanya untuk ONLINE'),
                new OA\Property(property: 'shiftId', type: 'string', maxLength: 64, nullable: true),
                new OA\Property(property: 'items', type: 'array', minItems: 1, maxItems: 30, items: new OA\Items(ref: '#/components/schemas/OrderItemInput')),
            ],
        )),
        responses: [
            new DataResponse('CashierOrderResult', 'Pesanan dibuat', response: 201),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(409, 'Shift belum dibuka atau nomor pesanan platform sudah tercatat'),
            new ErrorResponse(422),
        ],
    )]
    public function store(CashierOrderRequest $request): JsonResponse
    {
        $result = $this->cashierOrders->create($this->auth($request), $request->validated());

        return ApiResponse::created([
            'session' => Presenter::session($result['session']),
            'order' => $result['order'],
            'payment' => $result['payment'],
        ]);
    }

    #[OA\Post(
        path: '/v1/cashier/orders/{id}/cancel',
        operationId: 'cancelCashierOrder',
        summary: 'Batalkan pesanan bungkus yang belum dibayar',
        description: 'Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Cashier'],
        parameters: [
            new PathId('ID sesi'),
        ],
        responses: [
            new DataResponse('Session', 'Pesanan dibatalkan'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Sudah dibayar atau sudah diserahkan'),
        ],
    )]
    public function cancel(Request $request, string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::session($this->cashierOrders->cancel($id, $this->auth($request))));
    }

    #[OA\Post(
        path: '/v1/cashier/orders/{id}/void',
        operationId: 'voidOnlineOrder',
        summary: 'Void pesanan aplikasi online',
        description: 'Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Cashier'],
        parameters: [
            new PathId('ID sesi'),
        ],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'reason', type: 'string', maxLength: 200, nullable: true),
            ],
        )),
        responses: [
            new DataResponse('Session', 'Pesanan di-void'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Bukan pesanan online aktif atau sudah diserahkan'),
            new ErrorResponse(422),
        ],
    )]
    public function void(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:200']]);

        return ApiResponse::ok(Presenter::session(
            $this->cashierOrders->voidOnline($id, $this->auth($request), $data['reason'] ?? null)
        ));
    }
}
