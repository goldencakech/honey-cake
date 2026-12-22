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

    /** Kasir memulai atau mengambil ulang pembayaran Midtrans untuk sesi BILL_REQUESTED. */
    public function startForSession(Request $request, string $id): JsonResponse
    {
        return ApiResponse::ok($this->payments->startForStaff($id, $this->auth($request)->userId));
    }

    /** Kasir memeriksa status Midtrans; pelunasan langsung dicatat bila sudah settlement. */
    public function refreshForSession(string $id): JsonResponse
    {
        return ApiResponse::ok($this->payments->refreshForStaff($id));
    }

    /** Kasir membatalkan pembayaran Midtrans yang ia mulai dan belum dibayar. */
    public function cancelForSession(string $id): JsonResponse
    {
        return ApiResponse::ok($this->payments->cancelForStaff($id));
    }

    public function notification(Request $request): JsonResponse
    {
        $this->payments->handleNotification($request->all());

        return response()->json(['status' => 'ok']);
    }
}
