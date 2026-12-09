<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\BillRequest;
use App\Http\Requests\CloseSessionRequest;
use App\Http\Requests\EnterSessionRequest;
use App\Http\Requests\ExtendSessionRequest;
use App\Repositories\OrderRepository;
use App\Repositories\SessionRepository;
use App\Services\PaymentService;
use App\Services\TableSessionService;
use App\Support\ApiResponse;
use App\Support\Presenter;
use App\Support\Status;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    public function __construct(
        private readonly SessionRepository $sessions,
        private readonly OrderRepository $orders,
        private readonly TableSessionService $tableSessions,
        private readonly PaymentService $payments,
    ) {}

    /** Daftar sesi (filter status). withOrders=1 menyertakan pesanan & total (layar Kasir). */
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

    public function show(string $id): JsonResponse
    {
        return ApiResponse::ok($this->withBill($this->sessions->findOrFail($id, message: 'Sesi tidak ditemukan.')));
    }

    public function enter(EnterSessionRequest $request): JsonResponse
    {
        return ApiResponse::ok($this->customerAccess($this->tableSessions->enter($request->validated('token'))));
    }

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

    public function current(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->customerView($this->auth($request)->session));
    }

    public function requestBill(BillRequest $request): JsonResponse
    {
        $session = $this->tableSessions->requestBill(
            $this->auth($request)->sessionId,
            $request->validated('paymentMethod'),
        );

        return ApiResponse::ok($this->customerView($session));
    }

    public function extend(ExtendSessionRequest $request, string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::session($this->tableSessions->extend($id, $request->validated('hours'))));
    }

    public function reopen(string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::session($this->tableSessions->reopen($id)));
    }

    public function rotateToken(string $id): JsonResponse
    {
        $result = $this->tableSessions->rotateToken($id);

        return ApiResponse::ok([
            'session' => Presenter::session($result['session']),
            'token' => $result['token'],
            'qrUrl' => $result['qrUrl'],
        ]);
    }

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
