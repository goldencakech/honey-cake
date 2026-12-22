<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderStatusRequest;
use App\Http\Requests\PlaceOrderRequest;
use App\OpenApi\DataResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\PathId;
use App\Services\OrderService;
use App\Support\ApiResponse;
use App\Support\Status;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    /** Pelanggan mengirim pesanan baru / susulan. Harga & meja dari server. */
    #[OA\Post(
        path: '/v1/orders',
        operationId: 'placeOrder',
        summary: 'Kirim pesanan',
        description: 'Harga dan nomor meja ditentukan server.',
        security: [['customerAuth' => []]],
        tags: ['Customer'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['items'],
            properties: [
                new OA\Property(property: 'items', type: 'array', minItems: 1, maxItems: 30, items: new OA\Items(ref: '#/components/schemas/OrderItemInput')),
            ],
        )),
        responses: [
            new DataResponse('PlacedOrder', 'Pesanan diterima', response: 201),
            new ErrorResponse(401),
            new ErrorResponse(403, 'Bukan token pelanggan atau sesi sudah meminta tagihan'),
            new ErrorResponse(410),
            new ErrorResponse(422, 'Isian tidak valid atau menu habis'),
            new ErrorResponse(429, 'Lebih dari 10 pesanan per menit'),
        ],
    )]
    public function store(PlaceOrderRequest $request): JsonResponse
    {
        $order = $this->orders->place($this->auth($request)->session, $request->validated('items'));

        return ApiResponse::created([
            'orderId' => $order['id'],
            'orderStatus' => $order['orderStatus'],
            'subtotal' => $order['subtotal'],
            'needsApproval' => $order['needsApproval'],
        ]);
    }

    #[OA\Get(
        path: '/v1/orders/mine',
        operationId: 'getMyOrders',
        summary: 'Pesanan pada sesi pelanggan',
        security: [['customerAuth' => []]],
        tags: ['Customer'],
        responses: [
            new DataResponse('CustomerOrders', 'Pesanan dan total'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(410),
            new ErrorResponse(429),
        ],
    )]
    public function mine(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->orders->mine($this->auth($request)->session));
    }

    #[OA\Get(
        path: '/v1/orders',
        operationId: 'getOrders',
        summary: 'Daftar pesanan',
        description: 'Role: waiter, cashier, kitchen (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Orders'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', description: 'PENDING, PREPARING, READY, DELIVERED, atau CANCELLED; pisahkan dengan koma', required: false, schema: new OA\Schema(type: 'string', example: 'PENDING,PREPARING')),
            new OA\Parameter(name: 'tableNumber', in: 'query', description: 'Nomor meja', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'sessionId', in: 'query', description: 'ID sesi', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'from', in: 'query', description: 'Dari tanggal', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', description: 'Sampai tanggal', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'limit', in: 'query', description: 'Jumlah data per halaman', required: false, schema: new OA\Schema(type: 'integer', default: 50, minimum: 1, maximum: 100)),
            new OA\Parameter(name: 'cursor', in: 'query', description: 'meta.nextCursor dari halaman sebelumnya', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new DataResponse('Order', 'Daftar pesanan', paged: true),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(422),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['status', 'tableNumber', 'sessionId', 'from', 'to']);
        $request->validate([
            'tableNumber' => ['sometimes', 'nullable', 'integer'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
        ]);

        return ApiResponse::page($this->orders->list($filters, $this->limit($request, 50), $this->cursor($request)));
    }

    #[OA\Patch(
        path: '/v1/orders/{id}/status',
        operationId: 'updateOrderStatus',
        summary: 'Ubah status pesanan',
        description: 'Urutan: PENDING, PREPARING, READY, DELIVERED. DELIVERED hanya untuk makan di tempat. Role: waiter, cashier, kitchen (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Orders'],
        parameters: [
            new PathId('ID pesanan'),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['status'],
            properties: [
                new OA\Property(property: 'status', type: 'string', enum: ['PREPARING', 'READY', 'DELIVERED']),
            ],
        )),
        responses: [
            new DataResponse('Order', 'Status diperbarui'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Urutan status tidak diizinkan atau pesanan belum disetujui'),
            new ErrorResponse(422),
        ],
    )]
    public function updateStatus(OrderStatusRequest $request, string $id): JsonResponse
    {
        return ApiResponse::ok($this->orders->changeStatus($id, $request->validated('status'), $this->auth($request)));
    }

    /** Serah terima bungkus (diambil pelanggan) / online (diserahkan ke driver). */
    #[OA\Patch(
        path: '/v1/orders/{id}/handover',
        operationId: 'handoverOrder',
        summary: 'Serah terima pesanan bungkus atau online',
        description: 'Role: waiter, cashier, kitchen (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Orders'],
        parameters: [
            new PathId('ID pesanan'),
        ],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'pickupCode', type: 'string', maxLength: 12, nullable: true),
            ],
        )),
        responses: [
            new DataResponse('Order', 'Pesanan diserahkan'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Pesanan belum READY, belum dibayar, atau makan di tempat'),
            new ErrorResponse(422, 'Kode ambil tidak cocok'),
        ],
    )]
    public function handover(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['pickupCode' => ['sometimes', 'nullable', 'string', 'max:12']]);

        return ApiResponse::ok($this->orders->handover($id, $data['pickupCode'] ?? null, $this->auth($request)));
    }

    #[OA\Patch(
        path: '/v1/orders/{id}/cancel',
        operationId: 'cancelOrder',
        summary: 'Batalkan pesanan',
        description: 'Role: waiter, cashier, kitchen (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Orders'],
        parameters: [
            new PathId('ID pesanan'),
        ],
        responses: [
            new DataResponse('Order', 'Pesanan dibatalkan'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Pesanan sudah siap, sudah dibayar, atau pembayaran online masih berjalan'),
        ],
    )]
    public function cancel(Request $request, string $id): JsonResponse
    {
        return ApiResponse::ok($this->orders->changeStatus($id, Status::ORDER_CANCELLED, $this->auth($request)));
    }

    #[OA\Patch(
        path: '/v1/orders/{id}/approve',
        operationId: 'approveOrder',
        summary: 'Setujui pesanan pertama',
        description: 'Role: waiter (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Orders'],
        parameters: [
            new PathId('ID pesanan'),
        ],
        responses: [
            new DataResponse('Order', 'Pesanan disetujui'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Pesanan tidak memerlukan persetujuan'),
        ],
    )]
    public function approve(string $id): JsonResponse
    {
        return ApiResponse::ok($this->orders->approve($id));
    }
}
