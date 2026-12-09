<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Repositories\DailyStatsRepository;
use App\Repositories\OrderRepository;
use App\Repositories\SessionRepository;
use App\Repositories\TableRepository;
use App\Support\Firestore\FirestoreClient;
use App\Support\Firestore\Transaction;
use App\Support\Status;
use Carbon\CarbonImmutable;

/**
 * Siklus hidup sesi meja (SDS 3.5.2):
 * ACTIVE -> BILL_REQUESTED -> CLOSED, ACTIVE -> EXPIRED, BILL_REQUESTED -> ACTIVE (reopen),
 * ACTIVE/BILL_REQUESTED -> CLOSED (tutup paksa Admin).
 */
class TableSessionService
{
    public function __construct(
        private readonly FirestoreClient $db,
        private readonly TableRepository $tables,
        private readonly SessionRepository $sessions,
        private readonly OrderRepository $orders,
        private readonly DailyStatsRepository $stats,
        private readonly JwtService $jwt,
        private readonly ShiftService $shifts,
    ) {}

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function qrUrl(string $token): string
    {
        return config('honeycake.customer_app_url').'/t/'.$token;
    }

    /**
     * Membuat sesi baru untuk meja (FR-005). Dijalankan dalam transaksi agar
     * satu meja hanya punya satu sesi berjalan.
     *
     * @return array{session: array, token: string, qrUrl: string}
     */
    public function create(string $tableId, string $staffId, ?bool $requireApproval = null): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = CarbonImmutable::now();

        $session = $this->db->transaction(function (Transaction $tx) use ($tableId, $staffId, $requireApproval, $token, $now) {
            $table = $this->tables->find($tableId, $tx);
            if (! $table || ! ($table['isActive'] ?? false) || ($table['isDeleted'] ?? false)) {
                throw ApiException::notFound('Meja tidak ditemukan.');
            }

            if ($table['currentSessionId']) {
                $current = $this->sessions->find($table['currentSessionId'], $tx);
                $stillRunning = $current && in_array($current['status'], [Status::SESSION_ACTIVE, Status::SESSION_BILL_REQUESTED], true);

                if ($stillRunning && ! $this->isOverdue($current, $now)) {
                    throw new ApiException(409, 'SESSION_ALREADY_ACTIVE', "Meja {$table['tableNumber']} masih memiliki sesi berjalan.");
                }

                // Sesi lama sudah lewat batas waktu: tandai EXPIRED sekarang.
                if ($stillRunning && $current['status'] === Status::SESSION_ACTIVE) {
                    $tx->update('table_sessions', $current['id'], ['status' => Status::SESSION_EXPIRED, 'closedAt' => $now]);
                }
            }

            $session = $tx->create('table_sessions', [
                'channel' => 'DINE_IN',
                'tableId' => $table['id'],
                'tableNumber' => $table['tableNumber'],
                'tokenHash' => self::hashToken($token),
                'status' => Status::SESSION_ACTIVE,
                'paymentMethod' => null,
                'requiresFirstOrderApproval' => $requireApproval ?? config('honeycake.session.require_first_order_approval'),
                'createdBy' => $staffId,
                'expiresAt' => $now->addHours(config('honeycake.session.ttl_hours')),
                'billRequestedAt' => null,
                'createdAt' => $now,
                'closedAt' => null,
            ]);

            $tx->update('tables', $table['id'], ['currentSessionId' => $session['id']]);

            return $session;
        });

        return ['session' => $session, 'token' => $token, 'qrUrl' => $this->qrUrl($token)];
    }

    public function createTakeaway(): array
    {
        $id = FirestoreClient::newId();
        $now = CarbonImmutable::now();
        $session = $this->sessions->create([
            'channel' => 'TAKEAWAY',
            'pickupCode' => strtoupper(substr($id, 0, 8)),
            'tableId' => null,
            'tableNumber' => null,
            'status' => Status::SESSION_ACTIVE,
            'paymentMethod' => null,
            'requiresFirstOrderApproval' => true,
            'createdBy' => null,
            'expiresAt' => $now->addHours(config('honeycake.session.ttl_hours')),
            'billRequestedAt' => null,
            'createdAt' => $now,
            'closedAt' => null,
        ], $id);

        return $this->customerAccess($session);
    }

    /** Membuat token QR baru untuk sesi berjalan (token lama tidak berlaku). */
    public function rotateToken(string $sessionId): array
    {
        $session = $this->sessions->findOrFail($sessionId, message: 'Sesi tidak ditemukan.');
        $this->assertStatus($session, [Status::SESSION_ACTIVE], 'ACTIVE');

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->sessions->update($sessionId, ['tokenHash' => self::hashToken($token)]);

        return ['session' => $session, 'token' => $token, 'qrUrl' => $this->qrUrl($token)];
    }

    /**
     * Menukar token QR menjadi JWT customer (FR-006).
     *
     * @return array{token: string, session: array, expiresIn: int}
     */
    public function enter(string $token): array
    {
        $session = $this->sessions->findByTokenHash(self::hashToken($token));
        if (! $session) {
            throw ApiException::invalidToken('QR Code tidak valid.');
        }

        return $this->customerAccess($this->ensureUsable($session));
    }

    private function customerAccess(array $session): array
    {
        $expiresAt = $session['expiresAt']->getTimestamp() + config('honeycake.jwt.customer_grace');

        return [
            'token' => $this->jwt->issueCustomerToken($session, $expiresAt),
            'session' => $session,
            'expiresIn' => $expiresAt - time(),
        ];
    }

    /**
     * Memastikan sesi masih dapat dipakai pelanggan. ACTIVE yang lewat batas
     * diubah menjadi EXPIRED (lazy check).
     */
    public function ensureUsable(array $session): array
    {
        if ($session['status'] === Status::SESSION_ACTIVE && $this->isOverdue($session, CarbonImmutable::now())) {
            $this->expire($session);
            throw ApiException::sessionExpired('Sesi meja sudah kedaluwarsa. Silakan hubungi pelayan.');
        }

        if ($session['status'] === Status::SESSION_CLOSED && ! ($session['forceClosedBy'] ?? null)) {
            throw new ApiException(410, 'SESSION_EXPIRED', 'Pembayaran sudah dikonfirmasi.', ['session' => ['paid']]);
        }
        if (in_array($session['status'], [Status::SESSION_CLOSED, Status::SESSION_EXPIRED], true)) {
            throw ApiException::sessionExpired();
        }

        return $session;
    }

    public function requestBill(string $sessionId, string $method): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($sessionId, $method) {
            $session = $this->sessions->findOrFail($sessionId, $tx);
            if ($session['status'] === Status::SESSION_BILL_REQUESTED) {
                throw new ApiException(409, 'INVALID_TRANSITION', 'Tagihan sudah diminta sebelumnya.');
            }
            $this->assertStatus($session, [Status::SESSION_ACTIVE], Status::SESSION_BILL_REQUESTED);

            $orders = array_filter(
                $this->orders->forSession($sessionId, $tx),
                fn ($order) => $order['orderStatus'] !== Status::ORDER_CANCELLED,
            );
            if ($orders === []) {
                throw new ApiException(422, 'VALIDATION_ERROR', 'Belum ada pesanan untuk ditagih.');
            }
            if (($session['channel'] ?? null) === 'TAKEAWAY' && array_filter($orders, fn ($order) => $order['needsApproval'] ?? false)) {
                throw new ApiException(409, 'ORDER_APPROVAL_REQUIRED', 'Tunggu staf menyetujui pesanan bungkus sebelum meminta tagihan.');
            }

            $changes = [
                'status' => Status::SESSION_BILL_REQUESTED,
                'paymentMethod' => $method,
                'billRequestedAt' => CarbonImmutable::now(),
            ];
            $tx->update('table_sessions', $sessionId, $changes);

            return array_merge($session, $changes);
        });
    }

    public function extend(string $sessionId, ?int $hours = null): array
    {
        $session = $this->sessions->findOrFail($sessionId, message: 'Sesi tidak ditemukan.');
        $this->assertStatus($session, [Status::SESSION_ACTIVE, Status::SESSION_BILL_REQUESTED], 'diperpanjang');

        $hours ??= config('honeycake.session.extend_hours');
        $base = max($session['expiresAt']->getTimestamp(), time());
        $expiresAt = CarbonImmutable::createFromTimestamp($base)->addHours($hours);

        $this->sessions->update($sessionId, ['expiresAt' => $expiresAt]);

        return array_merge($session, ['expiresAt' => $expiresAt]);
    }

    public function reopen(string $sessionId): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($sessionId) {
            $session = $this->sessions->findOrFail($sessionId, $tx, 'Sesi tidak ditemukan.');
            $this->assertStatus($session, [Status::SESSION_BILL_REQUESTED], Status::SESSION_ACTIVE);
            if (self::isCashierOrder($session)) {
                throw new ApiException(409, 'INVALID_TRANSITION', 'Pesanan kasir tidak bisa dibuka kembali. Batalkan lalu buat pesanan baru.');
            }
            $changes =['status' => Status::SESSION_ACTIVE, 'paymentMethod' => null, 'billRequestedAt' => null];
            $now = CarbonImmutable::now();
            if ($this->isOverdue($session, $now)) {
                $changes['expiresAt'] = $now->addHours(config('honeycake.session.extend_hours'));
            }
            $tx->update('table_sessions', $sessionId, $changes);

            return array_merge($session, $changes);
        });
    }

    /**
     * Konfirmasi pembayaran & tutup sesi (FR-011). Satu transaksi:
     * buat payments, tambah daily_stats, sesi CLOSED, kosongkan meja.
     */
    public function close(string $sessionId, string $staffId, ?string $method = null, ?string $expectedShiftId = null, ?int $expectedTotal = null): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($sessionId, $staffId, $method, $expectedShiftId, $expectedTotal) {
            $session = $this->sessions->findOrFail($sessionId, $tx, 'Sesi tidak ditemukan.');
            $this->assertStatus($session, [Status::SESSION_BILL_REQUESTED], Status::SESSION_CLOSED);

            $orders = $this->orders->forSession($sessionId, $tx);
            $table = $this->sessionTable($session, $tx);
            $now = CarbonImmutable::now();
            $method ??= $session['paymentMethod'] ?? 'CASH';
            $total = OrderRepository::billTotal($orders);
            if ($expectedTotal !== null && $total !== $expectedTotal) {
                throw new ApiException(409, 'BILL_CHANGED', 'Total tagihan berubah. Periksa ulang sebelum mengonfirmasi pembayaran.');
            }

            $payment = $this->settle($tx, $session, $orders, $staffId, $method, $expectedShiftId, $now);

            $changes = ['status' => Status::SESSION_CLOSED, 'paymentMethod' => $method, 'closedAt' => $now, 'paymentId' => $payment['id']];
            $tx->update('table_sessions', $sessionId, $changes);

            if ($table && $table['currentSessionId'] === $sessionId) {
                $tx->update('tables', $table['id'], ['currentSessionId' => null]);
            }

            return ['session' => array_merge($session, $changes), 'payment' => $payment];
        });
    }

    /**
     * Mencatat pembayaran sebuah sesi di dalam transaksi: shift kasir,
     * dokumen payments (berlabel channel/platform), dan agregat daily_stats.
     * Dipakai penutupan sesi dine-in/bungkus dan pesanan online kasir.
     *
     * @param  array  $extra  field tambahan payments (mis. komisi platform)
     */
    public function settle(Transaction $tx, array $session, array $orders, string $staffId, string $method, ?string $expectedShiftId, CarbonImmutable $now, array $extra = [], ?string $paymentId = null): array
    {
        $itemCounts = [];
        foreach ($orders as $order) {
            if ($order['orderStatus'] === Status::ORDER_CANCELLED) {
                continue;
            }
            foreach ($order['orderItems'] as $item) {
                $itemCounts[$item['menuId']] = ($itemCounts[$item['menuId']] ?? 0) + (int) $item['quantity'];
            }
        }

        if ($itemCounts === []) {
            throw ApiException::validation('Tidak ada pesanan yang bisa dibayar.');
        }

        $total = OrderRepository::billTotal($orders);
        $shiftId = $this->shifts->recordPayment($tx, $staffId, $method, $total, $expectedShiftId);
        $payment = $tx->create('payments', [
            'sessionId' => $session['id'],
            'shiftId' => $shiftId,
            'channel' => $session['channel'] ?? Status::CHANNEL_DINE_IN,
            'platform' => $session['platform'] ?? null,
            'externalOrderId' => $session['externalOrderId'] ?? null,
            'pickupCode' => $session['pickupCode'] ?? null,
            'customerName' => $session['customerName'] ?? null,
            'tableNumber' => $session['tableNumber'],
            'method' => $method,
            'totalAmount' => $total,
            'status' => 'PAID',
            'confirmedBy' => $staffId,
            'paidAt' => $now,
        ] + $extra, $paymentId);

        $this->stats->record($tx, $now->format('Y-m-d'), $total, $itemCounts);

        return $payment;
    }

    /** Tutup paksa oleh Admin (pelanggan pergi tanpa tagihan). Tidak mencatat pembayaran. */
    public function forceClose(string $sessionId, string $staffId): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($sessionId, $staffId) {
            $session = $this->sessions->findOrFail($sessionId, $tx, 'Sesi tidak ditemukan.');
            $this->assertStatus($session, [Status::SESSION_ACTIVE, Status::SESSION_BILL_REQUESTED], Status::SESSION_CLOSED);
            $table = $this->sessionTable($session, $tx);

            $changes = ['status' => Status::SESSION_CLOSED, 'closedAt' => CarbonImmutable::now(), 'forceClosedBy' => $staffId];
            $tx->update('table_sessions', $sessionId, $changes);
            if ($table && $table['currentSessionId'] === $sessionId) {
                $tx->update('tables', $table['id'], ['currentSessionId' => null]);
            }

            return array_merge($session, $changes);
        });
    }

    public function expire(array $session): void
    {
        $this->db->transaction(function (Transaction $tx) use ($session) {
            $fresh = $this->sessions->find($session['id'], $tx);
            if (! $fresh || $fresh['status'] !== Status::SESSION_ACTIVE) {
                return;
            }
            $table = $this->sessionTable($fresh, $tx);

            $tx->update('table_sessions', $fresh['id'], ['status' => Status::SESSION_EXPIRED, 'closedAt' => CarbonImmutable::now()]);
            if ($table && $table['currentSessionId'] === $fresh['id']) {
                $tx->update('tables', $table['id'], ['currentSessionId' => null]);
            }
        });
    }

    /** Dipanggil scheduler: rapikan semua sesi ACTIVE yang lewat batas. */
    public function expireOverdue(): int
    {
        $overdue = $this->sessions->overdueActive(CarbonImmutable::now());
        foreach ($overdue as $session) {
            $this->expire($session);
        }

        return count($overdue);
    }

    /** Sesi tanpa QR yang dibuat kasir (bungkus/online), bukan oleh pelanggan. */
    public static function isCashierOrder(array $session): bool
    {
        return ($session['source'] ?? null) === 'CASHIER';
    }

    private function isOverdue(array $session, CarbonImmutable $now): bool
    {
        return $session['expiresAt'] instanceof \DateTimeInterface && $session['expiresAt'] <= $now;
    }

    private function sessionTable(array $session, Transaction $tx): ?array
    {
        return $session['tableId'] ? $this->tables->find($session['tableId'], $tx) : null;
    }

    private function assertStatus(array $session, array $allowed, string $target): void
    {
        if (! in_array($session['status'], $allowed, true)) {
            throw ApiException::invalidTransition($session['status'], $target);
        }
    }
}
