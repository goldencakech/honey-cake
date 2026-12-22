<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\BillRequest;
use App\Http\Requests\CloseSessionRequest;
use App\Http\Requests\EnterSessionRequest;
use App\Http\Requests\ExtendSessionRequest;
use App\OpenApi\DataResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\PathId;
use App\Repositories\OrderRepository;
use App\Repositories\SessionRepository;
use App\Services\PaymentService;
use App\Services\TableSessionService;
use App\Support\ApiResponse;
use App\Support\Presenter;
use App\Support\Status;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class SessionController extends Controller
{
    public function __construct(
        private readonly SessionRepository $sessions,
        private readonly OrderRepository $orders,
        private readonly TableSessionService $tableSessions,
        private readonly PaymentService $payments,
    ) {}

    /** Daftar sesi (filter status). withOrders=1 menyertakan pesanan & total (layar Kasir). */
    #[OA\Get(
        path: '/v1/sessions',
        operationId: 'getSessions',
        summary: 'Daftar sesi',
        description: 'Role: waiter, cashier, kitchen (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Sessions'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', description: 'ACTIVE, BILL_REQUESTED, CLOSED, atau EXPIRED; pisahkan dengan koma', required: false, schema: new OA\Schema(type: 'string', example: 'ACTIVE,BILL_REQUESTED')),
            new OA\Parameter(name: 'withOrders', in: 'query', description: '1 untuk menyertakan pesanan dan total', required: false, schema: new OA\Schema(type: 'integer', enum: [0, 1])),
            new OA\Parameter(name: 'limit', in: 'query', description: 'Jumlah data per halaman', required: false, schema: new OA\Schema(type: 'integer', default: 20, minimum: 1, maximum: 100)),
            new OA\Parameter(name: 'cursor', in: 'query', description: 'meta.nextCursor dari halaman sebelumnya', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new DataResponse('SessionBill', 'Daftar sesi; orders, total, undeliveredCount, dan onlinePayment hanya ada bila withOrders=1', paged: true),
            new ErrorResponse(401),
            new ErrorResponse(403),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $query = $this->sessions->query();
        $status = $request->query('status');
        if (is_string($status) && $status !== '') {
            $statuses = array_values(array_intersect(explode(',', $status), Status::SESSION_STATUSES));
            count($statuses) === 1
                ? $query->where('status', '==', $statuses[0])
                : $query->where('status', 'in', $statuses ?: ['__none__']);
        }
        $query->orderBy('createdAt', 'desc');

        $page = $this->sessions->paginate($query, $this->limit($request), $this->cursor($request));
        $withOrders = $request->boolean('withOrders');

        return ApiResponse::page($page, fn ($s) => $withOrders ? $this->withBill($s) : Presenter::session($s));
    }

    #[OA\Get(
        path: '/v1/sessions/{id}',
        operationId: 'getSession',
        summary: 'Detail sesi beserta tagihan',
        description: 'Role: waiter, cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Sessions'],
        parameters: [
            new PathId('ID sesi'),
        ],
        responses: [
            new DataResponse('SessionBill', 'Detail sesi'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
        ],
    )]
    public function show(string $id): JsonResponse
    {
        return ApiResponse::ok($this->withBill($this->sessions->findOrFail($id, message: 'Sesi tidak ditemukan.')));
    }

    #[OA\Post(
        path: '/v1/sessions/enter',
        operationId: 'enterSession',
        summary: 'Masuk dengan token QR',
        description: 'Menukar token QR menjadi accessToken. Tempel hasilnya di Authorize, bagian customerAuth.',
        tags: ['Customer'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['token'],
            properties: [
                new OA\Property(property: 'token', type: 'string', minLength: 20, maxLength: 100, description: 'Bagian terakhir dari qrUrl'),
            ],
        )),
        responses: [
            new DataResponse('CustomerAccess', 'Token pelanggan'),
            new ErrorResponse(401, 'QR tidak valid'),
            new ErrorResponse(410),
            new ErrorResponse(422),
            new ErrorResponse(429, 'Lebih dari 20 kali per menit'),
        ],
    )]
    public function enter(EnterSessionRequest $request): JsonResponse
    {
        return ApiResponse::ok($this->customerAccess($this->tableSessions->enter($request->validated('token'))));
    }

    #[OA\Post(
        path: '/v1/sessions/takeaway',
        operationId: 'createPublicTakeaway',
        summary: 'Buat sesi bungkus mandiri',
        description: 'Hanya aktif bila PUBLIC_TAKEAWAY_ENABLED=true.',
        tags: ['Customer'],
        responses: [
            new DataResponse('CustomerAccess', 'Sesi bungkus dibuat', response: 201),
            new ErrorResponse(404, 'Fitur tidak diaktifkan'),
            new ErrorResponse(429),
        ],
    )]
    public function takeaway(): JsonResponse
    {
        if (! config('honeycake.session.public_takeaway')) {
            throw ApiException::notFound('Pesanan bungkus dibuat di kasir.');
        }

        return ApiResponse::created($this->customerAccess($this->tableSessions->createTakeaway()));
    }

    private function customerAccess(array $result): array
    {
        return [
            'accessToken' => $result['token'],
            'tokenType' => 'Bearer',
            'expiresIn' => $result['expiresIn'],
            'session' => $this->customerView($result['session']),
        ];
    }

    #[OA\Get(
        path: '/v1/sessions/current',
        operationId: 'getCurrentSession',
        summary: 'Sesi pelanggan saat ini',
        security: [['customerAuth' => []]],
        tags: ['Customer'],
        responses: [
            new DataResponse('CustomerSession', 'Sesi pelanggan'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(410),
            new ErrorResponse(429),
        ],
    )]
    public function current(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->customerView($this->auth($request)->session));
    }

    #[OA\Post(
        path: '/v1/sessions/current/bill-request',
        operationId: 'requestBill',
        summary: 'Minta tagihan',
        security: [['customerAuth' => []]],
        tags: ['Customer'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['paymentMethod'],
            properties: [
                new OA\Property(property: 'paymentMethod', type: 'string', enum: ['M_BANKING', 'E_WALLET', 'CASH']),
            ],
        )),
        responses: [
            new DataResponse('CustomerSession', 'Tagihan diminta'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(409, 'Tagihan sudah diminta atau pesanan belum disetujui'),
            new ErrorResponse(410),
            new ErrorResponse(422, 'Isian tidak valid atau belum ada pesanan'),
            new ErrorResponse(429),
        ],
    )]
    public function requestBill(BillRequest $request): JsonResponse
    {
        $session = $this->tableSessions->requestBill(
            $this->auth($request)->sessionId,
            $request->validated('paymentMethod'),
        );

        return ApiResponse::ok($this->customerView($session));
    }

    #[OA\Post(
        path: '/v1/sessions/{id}/extend',
        operationId: 'extendSession',
        summary: 'Perpanjang sesi',
        description: 'Role: waiter (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Sessions'],
        parameters: [
            new PathId('ID sesi'),
        ],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'hours', type: 'integer', minimum: 1, maximum: 8, example: 2),
            ],
        )),
        responses: [
            new DataResponse('Session', 'Sesi diperpanjang'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Sesi sudah berakhir'),
            new ErrorResponse(422),
        ],
    )]
    public function extend(ExtendSessionRequest $request, string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::session($this->tableSessions->extend($id, $request->validated('hours'))));
    }

    #[OA\Post(
        path: '/v1/sessions/{id}/reopen',
        operationId: 'reopenSession',
        summary: 'Buka kembali sesi yang sudah minta tagihan',
        description: 'Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Sessions'],
        parameters: [
            new PathId('ID sesi'),
        ],
        responses: [
            new DataResponse('Session', 'Sesi aktif kembali'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Status sesi tidak sesuai atau pembayaran online masih berjalan'),
        ],
    )]
    public function reopen(string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::session($this->tableSessions->reopen($id)));
    }

    #[OA\Post(
        path: '/v1/sessions/{id}/rotate-token',
        operationId: 'rotateSessionToken',
        summary: 'Buat QR baru',
        description: 'Role: waiter (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Sessions'],
        parameters: [
            new PathId('ID sesi'),
        ],
        responses: [
            new DataResponse('SessionQr', 'QR baru; QR lama tidak berlaku'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Sesi sudah berakhir atau pesanan kasir'),
        ],
    )]
    public function rotateToken(string $id): JsonResponse
    {
        $result = $this->tableSessions->rotateToken($id);

        return ApiResponse::ok([
            'session' => Presenter::session($result['session']),
            'token' => $result['token'],
            'qrUrl' => $result['qrUrl'],
        ]);
    }

    #[OA\Post(
        path: '/v1/sessions/{id}/close',
        operationId: 'closeSession',
        summary: 'Konfirmasi pembayaran dan tutup sesi',
        description: 'Sesi QR hanya bisa dikonfirmasi untuk CASH. Kasir harus punya shift yang terbuka. Role: cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Sessions'],
        parameters: [
            new PathId('ID sesi'),
        ],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'paymentMethod', type: 'string', enum: ['M_BANKING', 'E_WALLET', 'CASH']),
                new OA\Property(property: 'shiftId', type: 'string', maxLength: 64),
                new OA\Property(property: 'expectedTotal', type: 'integer', minimum: 0, description: 'Ditolak bila berbeda dari total sebenarnya'),
            ],
        )),
        responses: [
            new DataResponse('SessionClosed', 'Sesi lunas dan ditutup'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Belum minta tagihan, shift belum dibuka, total berubah, atau harus dibayar lewat Midtrans'),
            new ErrorResponse(422),
        ],
    )]
    public function close(CloseSessionRequest $request, string $id): JsonResponse
    {
        $result = $this->tableSessions->close(
            $id,
            $this->auth($request)->userId,
            $request->validated('paymentMethod'),
            $request->validated('shiftId'),
            $request->has('expectedTotal') ? (int) $request->validated('expectedTotal') : null,
        );

        return ApiResponse::ok([
            'session' => Presenter::session($result['session']),
            'payment' => $result['payment'],
        ]);
    }

    #[OA\Post(
        path: '/v1/sessions/{id}/force-close',
        operationId: 'forceCloseSession',
        summary: 'Tutup paksa sesi tanpa pembayaran',
        description: 'Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Sessions'],
        parameters: [
            new PathId('ID sesi'),
        ],
        responses: [
            new DataResponse('Session', 'Sesi ditutup'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409),
        ],
    )]
    public function forceClose(Request $request, string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::session($this->tableSessions->forceClose($id, $this->auth($request)->userId)));
    }

    private function withBill(array $session): array
    {
        $orders = $this->orders->forSession($session['id']);

        return Presenter::session($session) + [
            'orders' => $orders,
            'total' => OrderRepository::billTotal($orders),
            'undeliveredCount' => count(array_filter(
                $orders,
                fn ($o) => ! in_array($o['orderStatus'], [Status::ORDER_DELIVERED, Status::ORDER_CANCELLED], true),
            )),
            'onlinePayment' => $this->payments->onlinePaymentSummary($session),
        ];
    }

    private function customerView(array $session): array
    {
        $method = $session['paymentMethod'] ?? null;

        return [
            'id' => $session['id'],
            'tableNumber' => $session['tableNumber'],
            'channel' => $session['channel'] ?? 'DINE_IN',
            'pickupCode' => $session['pickupCode'] ?? null,
            'status' => $session['status'],
            'paymentMethod' => $method,
            'expiresAt' => $session['expiresAt'],
            'billRequestedAt' => $session['billRequestedAt'] ?? null,
            'paymentInfo' => $method === 'CASH' ? config('honeycake.payment_info.CASH') : null,
        ];
    }
}
