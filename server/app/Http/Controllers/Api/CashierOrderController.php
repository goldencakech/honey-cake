<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CashierOrderRequest;
use App\Services\CashierOrderService;
use App\Support\ApiResponse;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashierOrderController extends Controller
{
    public function __construct(private readonly CashierOrderService $cashierOrders) {}

    /** Kasir membuat pesanan bungkus atau pesanan aplikasi online (tanpa meja). */
    public function store(CashierOrderRequest $request): JsonResponse
    {
        $result = $this->cashierOrders->create($this->auth($request), $request->validated());

        return ApiResponse::created([
            'session' => Presenter::session($result['session']),
            'order' => $result['order'],
            'payment' => $result['payment'],
        ]);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::session($this->cashierOrders->cancel($id, $this->auth($request))));
    }

    public function void(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:200']]);

        return ApiResponse::ok(Presenter::session(
            $this->cashierOrders->voidOnline($id, $this->auth($request), $data['reason'] ?? null)
        ));
    }
}
