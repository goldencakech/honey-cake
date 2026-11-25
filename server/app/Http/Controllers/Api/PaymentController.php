<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function start(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->payments->startOnlinePayment($this->auth($request)->sessionId));
    }

    public function refresh(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->payments->refreshOnlinePayment($this->auth($request)->sessionId));
    }

    public function refresh(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->payments->refreshOnlinePayment($this->auth($request)->sessionId));
    }

    public function refresh(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->payments->refreshOnlinePayment($this->auth($request)->sessionId));
    }

    /** Kasir membuat atau mengambil ulang link Midtrans untuk sesi BILL_REQUESTED. */
    public function startForSession(string $id): JsonResponse
    {
        return ApiResponse::ok($this->payments->startOnlinePayment($id));
    }

    public function notification(Request $request): JsonResponse
    {
        $this->payments->handleNotification($request->all());

        return response()->json(['status' => 'ok']);
    }
}
