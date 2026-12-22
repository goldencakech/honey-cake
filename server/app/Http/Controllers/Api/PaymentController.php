<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\OpenApi\DataResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\PathId;
use App\Services\PaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    #[OA\Post(
        path: '/v1/sessions/current/payment',
        operationId: 'startPayment',
        summary: 'Mulai pembayaran online',
        description: 'Tagihan harus sudah diminta dengan E_WALLET atau M_BANKING.',
        security: [['customerAuth' => []]],
        tags: ['Customer'],
        responses: [
            new DataResponse('PaymentAttempt', 'Link pembayaran Midtrans'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(409, 'Belum minta tagihan, metode CASH, atau pembayaran sedang disiapkan'),
            new ErrorResponse(410),
            new ErrorResponse(422),
            new ErrorResponse(429),
            new ErrorResponse(502, 'Midtrans gagal menjawab'),
            new ErrorResponse(503, 'Kunci Midtrans belum diisi'),
        ],
    )]
    public function start(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->payments->startOnlinePayment($this->auth($request)->sessionId));
    }

    #[OA\Post(
        path: '/v1/sessions/current/payment/refresh',
        operationId: 'refreshPayment',
        summary: 'Cek status pembayaran ke Midtrans',
        security: [['customerAuth' => []]],
        tags: ['Customer'],
        responses: [
            new DataResponse('PaymentStatus', 'Status pembayaran terbaru'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(409, 'Tidak ada pembayaran yang menunggu'),
            new ErrorResponse(410),
            new ErrorResponse(429),
            new ErrorResponse(502, 'Midtrans gagal menjawab'),
            new ErrorResponse(503, 'Kunci Midtrans belum diisi'),
        ],
    )]
    public function refresh(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->payments->refreshOnlinePayment($this->auth($request)->sessionId));
    }

    /** Kasir membuat atau mengambil ulang link Midtrans untuk sesi BILL_REQUESTED. */
    #[OA\Post(
        path: '/v1/sessions/{id}/payment',
        operationId: 'startSessionPayment',
        summary: 'Buat atau ambil ulang link Midtrans untuk sesi',
        description: 'Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Payments'],
        parameters: [
            new PathId('ID sesi'),
        ],
        responses: [
            new DataResponse('PaymentAttempt', 'Link pembayaran Midtrans'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Status sesi tidak sesuai atau pembayaran sedang disiapkan'),
            new ErrorResponse(422),
            new ErrorResponse(502, 'Midtrans gagal menjawab'),
            new ErrorResponse(503, 'Kunci Midtrans belum diisi'),
        ],
    )]
    public function startForSession(string $id): JsonResponse
    {
        return ApiResponse::ok($this->payments->startOnlinePayment($id));
    }

    #[OA\Post(
        path: '/v1/payments/midtrans/notification',
        operationId: 'midtransNotification',
        summary: 'Notifikasi dari Midtrans (webhook)',
        description: 'Dipanggil oleh Midtrans. signature_key = SHA-512 dari order_id + status_code + gross_amount + Server Key. Bila tidak cocok, isi notifikasi diabaikan dan status diambil langsung dari Midtrans.',
        tags: ['Payments'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['order_id', 'status_code', 'gross_amount', 'transaction_status', 'signature_key'],
            properties: [
                new OA\Property(property: 'order_id', type: 'string'),
                new OA\Property(property: 'status_code', type: 'string', example: '200'),
                new OA\Property(property: 'gross_amount', type: 'string', example: '80000.00'),
                new OA\Property(property: 'transaction_status', type: 'string', example: 'settlement'),
                new OA\Property(property: 'fraud_status', type: 'string', example: 'accept'),
                new OA\Property(property: 'signature_key', type: 'string'),
            ],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Notifikasi diterima', content: new OA\JsonContent(properties: [new OA\Property(property: 'status', type: 'string', example: 'ok')])),
            new ErrorResponse(401, 'Tanda tangan tidak valid dan order tidak dikenal'),
            new ErrorResponse(404, 'Pembayaran tidak ditemukan'),
            new ErrorResponse(409, 'Sesi tidak dapat menerima pembayaran'),
            new ErrorResponse(422, 'Jumlah tidak sesuai'),
            new ErrorResponse(502, 'Status tidak bisa dipastikan ke Midtrans'),
        ],
    )]
    public function notification(Request $request): JsonResponse
    {
        $this->payments->handleNotification($request->all());

        return response()->json(['status' => 'ok']);
    }
}
