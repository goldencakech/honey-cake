<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderStatusRequest;
use App\Http\Requests\PlaceOrderRequest;
use App\Services\OrderService;
use App\Support\ApiResponse;
use App\Support\Status;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    /** Pelanggan mengirim pesanan baru / susulan. Harga & meja dari server. */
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

    public function mine(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->orders->mine($this->auth($request)->session));
    }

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

    public function updateStatus(OrderStatusRequest $request, string $id): JsonResponse
    {
        return ApiResponse::ok($this->orders->changeStatus($id, $request->validated('status'), $this->auth($request)));
    }

    /** Serah terima bungkus (diambil pelanggan) / online (diserahkan ke driver). */
    public function handover(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['pickupCode' => ['sometimes', 'nullable', 'string', 'max:12']]);

        return ApiResponse::ok($this->orders->handover($id, $data['pickupCode'] ?? null, $this->auth($request)));
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        return ApiResponse::ok($this->orders->changeStatus($id, Status::ORDER_CANCELLED, $this->auth($request)));
    }

    public function approve(string $id): JsonResponse
    {
        return ApiResponse::ok($this->orders->approve($id));
    }
}
