<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Repositories\DailyStatsRepository;
use App\Repositories\OrderRepository;
use App\Repositories\SessionRepository;
use App\Support\AuthContext;
use App\Support\Firestore\FirestoreClient;
use App\Support\Firestore\FirestoreException;
use App\Support\Firestore\Transaction;
use App\Support\Status;
use Carbon\CarbonImmutable;

/**
 * Pesanan tanpa meja yang dibuat kasir:
 * - TAKEAWAY (bungkus): langsung masuk dapur, menunggu pembayaran di kasir.
 * - ONLINE (GoFood/GrabFood/ShopeeFood): langsung masuk dapur dan lunas via PLATFORM.
 * Dibuat staf, jadi tidak memerlukan persetujuan pesanan.
 */
class CashierOrderService
{
    public const PLATFORM_LABEL = ['GOFOOD' => 'GoFood', 'GRABFOOD' => 'GrabFood', 'SHOPEEFOOD' => 'ShopeeFood'];

    public function __construct(
        private readonly FirestoreClient $db,
        private readonly OrderService $orderService,
        private readonly TableSessionService $tableSessions,
        private readonly SessionRepository $sessions,
        private readonly OrderRepository $orders,
        private readonly ShiftService $shifts,
        private readonly DailyStatsRepository $stats,
    ) {}

    /**
     * @param  array{type: string, items: list<array>, customerName?: ?string, platform?: string, externalOrderId?: string, commission?: ?int, shiftId?: ?string}  $input
     * @return array{session: array, order: array, payment: ?array}
     */
    public function create(AuthContext $staff, array $input): array
    {
        ['orderItems' => $orderItems, 'subtotal' => $subtotal] = $this->orderService->buildItems($input['items']);
        $customerName = trim(strip_tags((string) ($input['customerName'] ?? '')));
        $customerName = $customerName === '' ? null : $customerName;

        return $input['type'] === Status::CHANNEL_ONLINE
            ? $this->createOnline($staff, $input, $orderItems, $subtotal, $customerName)
            : $this->createTakeaway($staff, $orderItems, $subtotal, $customerName);
    }

    private function createTakeaway(AuthContext $staff, array $orderItems, int $subtotal, ?string $customerName): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($staff, $orderItems, $subtotal, $customerName) {
            $now = CarbonImmutable::now();
            $id = FirestoreClient::newId();
            $session = $tx->create('table_sessions', $this->sessionDoc($staff, $now, [
                'channel' => Status::CHANNEL_TAKEAWAY,
                'pickupCode' => strtoupper(substr($id, 0, 6)),
                'customerName' => $customerName,
                // Langsung muncul di antrean Kasir untuk dibayar.
                'status' => Status::SESSION_BILL_REQUESTED,
                'paymentMethod' => null,
            ]), $id);
            $order = $this->orderService->createOrder($tx, $session, $orderItems, $subtotal, false, $staff->userId, $now);

            return ['session' => $session, 'order' => $order, 'payment' => null];
        });
    }

    private function createOnline(AuthContext $staff, array $input, array $orderItems, int $subtotal, ?string $customerName): array
    {
        $platform = $input['platform'];
        $externalOrderId = strtoupper(trim($input['externalOrderId']));
        $commission = isset($input['commission']) ? (int) $input['commission'] : null;
        if ($commission !== null && $commission > $subtotal) {
            throw ApiException::validation('Komisi tidak boleh melebihi total pesanan.', ['commission' => ['Komisi melebihi total pesanan.']]);
        }
        $paymentId = DeliverySalesService::key($platform, $externalOrderId);

        try {
            return $this->db->transaction(function (Transaction $tx) use ($staff, $input, $platform, $externalOrderId, $commission, $paymentId, $orderItems, $subtotal, $customerName) {
                $existingPayment = $tx->get('payments', $paymentId);
                if ($existingPayment && ($existingPayment['status'] ?? 'PAID') !== 'VOIDED') {
                    throw $this->duplicate($platform, $externalOrderId);
                }
                // Transaksi yang lebih dulu diimpor dari CSV dipindahkan ke pesanan kasir
                // agar tidak tercatat dua kali; potongannya dipakai bila komisi belum diisi.
                $imported = $tx->get(DeliverySalesService::COLLECTION, $paymentId);
                $settlement = null;
                if ($imported) {
                    $commission ??= (int) $imported['deductions'];
                    $settlement = [
                        'gross' => (int) $imported['gross'],
                        'deductions' => (int) $imported['deductions'],
                        'net' => (int) $imported['net'],
                        'date' => $imported['date'],
                    ];
                    $tx->delete(DeliverySalesService::COLLECTION, $paymentId);
                }
                $baseGross = $settlement ? max($subtotal, $settlement['gross']) : $subtotal;
                if ($commission !== null && $commission > $baseGross) {
                    throw ApiException::validation('Komisi tidak boleh melebihi total pesanan.', ['commission' => ['Komisi melebihi total pesanan.']]);
                }

                $now = CarbonImmutable::now();
                $session = $tx->create('table_sessions', $this->sessionDoc($staff, $now, [
                    'channel' => Status::CHANNEL_ONLINE,
                    'platform' => $platform,
                    'externalOrderId' => $externalOrderId,
                    'pickupCode' => null,
                    'customerName' => $customerName,
                    'status' => Status::SESSION_CLOSED,
                    'paymentMethod' => Status::PAYMENT_PLATFORM,
                    'closedAt' => $now,
                    'paymentId' => $paymentId,
                ]));
                $order = $this->orderService->createOrder($tx, $session, $orderItems, $subtotal, false, $staff->userId, $now);
                if ($existingPayment && ($existingPayment['status'] ?? null) === 'VOIDED') {
                    $tx->delete('payments', $paymentId);
                }
                $payment = $this->tableSessions->settle(
                    $tx, $session, [$order], $staff->userId, Status::PAYMENT_PLATFORM, $input['shiftId'] ?? null, $now,
                    [
                        'commission' => $commission,
                        'netAmount' => $commission === null ? null : max(0, $baseGross - $commission),
                        'settlement' => $settlement,
                        'reconciledAt' => $imported ? $now : null,
                    ],
                    $paymentId,
                );

                return ['session' => $session, 'order' => $order, 'payment' => $payment];
            });
        } catch (FirestoreException $e) {
            // Dua kasir memasukkan ID yang sama bersamaan: precondition create gagal.
            if ($e->isAlreadyExists()) {
                throw $this->duplicate($platform, $externalOrderId);
            }
            throw $e;
        }
    }

    /**
     * Membatalkan pesanan bungkus kasir yang belum dibayar (pelanggan batal).
     * Pesanan PENDING/PREPARING/READY dibatalkan agar tidak nyangkut di dapur;
     * ditolak jika pesanan sudah DELIVERED.
     */
    public function cancel(string $sessionId, AuthContext $staff): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($sessionId, $staff) {
            $session = $this->sessions->findOrFail($sessionId, $tx, 'Pesanan tidak ditemukan.');
            if (! TableSessionService::isCashierOrder($session) || $session['status'] !== Status::SESSION_BILL_REQUESTED) {
                throw new ApiException(409, 'INVALID_TRANSITION', 'Hanya pesanan bungkus kasir yang belum dibayar yang bisa dibatalkan.');
            }
            if ($this->tableSessions->hasPendingGatewayPayment($tx, $session)) {
                throw new ApiException(409, 'PAYMENT_PENDING', 'Batalkan pembayaran online sebelum membatalkan pesanan.');
            }

            $sessionOrders = $this->orders->forSession($sessionId, $tx);
            foreach ($sessionOrders as $order) {
                if ($order['orderStatus'] === Status::ORDER_DELIVERED) {
                    throw new ApiException(409, 'ORDER_ALREADY_DELIVERED', 'Pesanan yang sudah diserahkan tidak bisa dibatalkan.');
                }
            }

            $now = CarbonImmutable::now();
            foreach ($sessionOrders as $order) {
                if ($order['orderStatus'] === Status::ORDER_CANCELLED) {
                    continue;
                }
                $history = $order['statusHistory'] ?? [];
                $history[] = ['status' => Status::ORDER_CANCELLED, 'at' => $now, 'by' => $staff->userId];
                $tx->update('orders', $order['id'], ['orderStatus' => Status::ORDER_CANCELLED, 'statusHistory' => $history, 'updatedAt' => $now]);
            }

            $changes = ['status' => Status::SESSION_CLOSED, 'closedAt' => $now, 'forceClosedBy' => $staff->userId];
            $tx->update('table_sessions', $sessionId, $changes);

            return array_merge($session, $changes);
        });
    }

    /**
     * Void/pembatalan pesanan ONLINE (GoFood/GrabFood/ShopeeFood) yang belum diserahkan ke driver.
     * Membalik pembayaran, agregat daily_stats, ringkasan shift, dan membatalkan pesanan di dapur.
     */
    public function voidOnline(string $sessionId, AuthContext $staff, ?string $reason = null): array
    {
        $cleanReason = $reason === null ? null : trim(strip_tags($reason));
        $cleanReason = $cleanReason === '' ? null : $cleanReason;

        return $this->db->transaction(function (Transaction $tx) use ($sessionId, $staff, $cleanReason) {
            $session = $this->sessions->findOrFail($sessionId, $tx, 'Pesanan tidak ditemukan.');
            if (
                ! TableSessionService::isCashierOrder($session)
                || ($session['channel'] ?? null) !== Status::CHANNEL_ONLINE
                || ! TableSessionService::isPaid($session)
                || ! empty($session['voidedAt'])
            ) {
                throw new ApiException(409, 'INVALID_TRANSITION', 'Hanya pesanan online aktif yang bisa di-void.');
            }

            $sessionOrders = $this->orders->forSession($sessionId, $tx);
            foreach ($sessionOrders as $order) {
                if ($order['orderStatus'] === Status::ORDER_DELIVERED) {
                    throw new ApiException(409, 'ORDER_ALREADY_DELIVERED', 'Pesanan online yang sudah diserahkan ke driver tidak bisa dibatalkan.');
                }
            }

            $paymentId = $session['paymentId'] ?? null;
            $payment = $paymentId ? $tx->get('payments', $paymentId) : null;
            if (! $payment || ($payment['status'] ?? 'PAID') !== 'PAID') {
                throw new ApiException(409, 'INVALID_TRANSITION', 'Pembayaran pesanan online tidak ditemukan atau sudah dibatalkan.');
            }

            $now = CarbonImmutable::now();
            $itemCounts = [];
            foreach ($sessionOrders as $order) {
                if ($order['orderStatus'] === Status::ORDER_CANCELLED) {
                    continue;
                }
                foreach ($order['orderItems'] as $item) {
                    $itemCounts[$item['menuId']] = ($itemCounts[$item['menuId']] ?? 0) + (int) $item['quantity'];
                }
                $history = $order['statusHistory'] ?? [];
                $history[] = ['status' => Status::ORDER_CANCELLED, 'at' => $now, 'by' => $staff->userId];
                $tx->update('orders', $order['id'], ['orderStatus' => Status::ORDER_CANCELLED, 'statusHistory' => $history, 'updatedAt' => $now]);
            }

            $total = (int) $payment['totalAmount'];
            $paidAt = $payment['paidAt'] instanceof \DateTimeInterface
                ? CarbonImmutable::instance($payment['paidAt'])->setTimezone(config('app.timezone'))
                : $now;

            $tx->update('payments', $paymentId, [
                'status' => 'VOIDED',
                'voidedAt' => $now,
                'voidedBy' => $staff->userId,
                'voidReason' => $cleanReason,
            ]);
            $this->shifts->reversePayment($tx, $payment['shiftId'] ?? null, $payment['method'], $total);
            $this->stats->reverse($tx, $paidAt->format('Y-m-d'), $total, $itemCounts);

            $changes = [
                'forceClosedBy' => $staff->userId,
                'voidedAt' => $now,
                'voidedBy' => $staff->userId,
                'voidReason' => $cleanReason,
            ];
            $tx->update('table_sessions', $sessionId, $changes);

            return array_merge($session, $changes);
        });
    }

    private function sessionDoc(AuthContext $staff, CarbonImmutable $now, array $fields): array
    {
        return array_merge([
            'source' => 'CASHIER',
            'tableId' => null,
            'tableNumber' => null,
            'tokenHash' => null,
            'requiresFirstOrderApproval' => false,
            'createdBy' => $staff->userId,
            'expiresAt' => $now->addHours(config('honeycake.session.ttl_hours')),
            'billRequestedAt' => $now,
            'createdAt' => $now,
            'closedAt' => null,
        ], $fields);
    }

    private function duplicate(string $platform, string $externalOrderId): ApiException
    {
        $label = self::PLATFORM_LABEL[$platform] ?? $platform;

        return new ApiException(409, 'DUPLICATE_EXTERNAL_ORDER', "Pesanan {$label} {$externalOrderId} sudah tercatat.", [
            'externalOrderId' => ["ID pesanan {$label} sudah dipakai."],
        ]);
    }
}
