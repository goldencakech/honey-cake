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

    /**
     * Membuat token QR baru untuk sesi berjalan (token lama tidak berlaku).
     * Juga diizinkan saat BILL_REQUESTED agar pelanggan yang kehilangan tab bisa masuk lagi
     * dan melanjutkan pembayaran; pemesanan tetap terkunci oleh OrderService.
     */
    public function rotateToken(string $sessionId): array
    {
        $session = $this->sessions->findOrFail($sessionId, message: 'Sesi tidak ditemukan.');
        $this->assertStatus($session, [Status::SESSION_ACTIVE, Status::SESSION_BILL_REQUESTED], 'QR baru');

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

        $session = $this->ensureUsable($session);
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

        if ($session['status'] === Status::SESSION_CLOSED && ! empty($session['forceClosedBy']) && empty($session['onlinePaymentSettled'])) {
            throw new ApiException(410, 'SESSION_FORCE_CLOSED', 'Sesi meja ditutup oleh admin.');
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

            $orders = $this->orders->forSession($sessionId, $tx);
            if (array_filter($orders, fn ($o) => $o['orderStatus'] !== Status::ORDER_CANCELLED) === []) {
                throw new ApiException(422, 'VALIDATION_ERROR', 'Belum ada pesanan untuk ditagih.');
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

            if (! empty($session['onlinePaymentId'])) {
                $payment = $tx->get('payments', $session['onlinePaymentId']);
                if ($payment && in_array($payment['status'] ?? null, ['CREATING', 'PENDING'], true)) {
                    throw new ApiException(409, 'PAYMENT_PENDING', 'Pembayaran online masih menunggu hasil dari Midtrans.');
                }
            }

            $changes = ['status' => Status::SESSION_ACTIVE, 'paymentMethod' => null, 'billRequestedAt' => null];
            if ($this->isOverdue($session, CarbonImmutable::now())) {
                $changes['expiresAt'] = CarbonImmutable::now()->addHours(config('honeycake.session.extend_hours'));
            }
            $tx->update('table_sessions', $sessionId, $changes);

            return array_merge($session, $changes);
        });
    }

    /**
     * Konfirmasi pembayaran & tutup sesi (FR-011). Satu transaksi:
     * buat payments, tambah daily_stats, sesi CLOSED, kosongkan meja.
     */
    public function close(string $sessionId, string $staffId, ?string $method = null): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($sessionId, $staffId, $method) {
            $session = $this->sessions->findOrFail($sessionId, $tx, 'Sesi tidak ditemukan.');
            $this->assertStatus($session, [Status::SESSION_BILL_REQUESTED], Status::SESSION_CLOSED);

            if (($session['paymentMethod'] ?? null) !== 'CASH' || ($method !== null && $method !== 'CASH')) {
                throw new ApiException(409, 'ONLINE_PAYMENT_REQUIRED', 'Pembayaran online hanya dapat dikonfirmasi oleh Midtrans.');
            }

            $orders = $this->orders->forSession($sessionId, $tx);
            $table = $this->tables->find($session['tableId'], $tx);
            $now = CarbonImmutable::now();
            $method = 'CASH';
            $total = OrderRepository::billTotal($orders);

            $itemCounts = [];
            foreach ($orders as $order) {
                if ($order['orderStatus'] === Status::ORDER_CANCELLED) {
                    continue;
                }
                foreach ($order['orderItems'] as $item) {
                    $itemCounts[$item['menuId']] = ($itemCounts[$item['menuId']] ?? 0) + (int) $item['quantity'];
                }
            }

            $payment = $tx->create('payments', [
                'sessionId' => $sessionId,
                'tableNumber' => $session['tableNumber'],
                'method' => $method,
                'totalAmount' => $total,
                'status' => 'PAID',
                'confirmedBy' => $staffId,
                'paidAt' => $now,
            ]);

            $this->stats->record($tx, $now->format('Y-m-d'), $total, $itemCounts);

            $changes = ['status' => Status::SESSION_CLOSED, 'paymentMethod' => $method, 'closedAt' => $now];
            $tx->update('table_sessions', $sessionId, $changes);

            if ($table && $table['currentSessionId'] === $sessionId) {
                $tx->update('tables', $table['id'], ['currentSessionId' => null]);
            }

            return ['session' => array_merge($session, $changes), 'payment' => $payment];
        });
    }

    public function settleGatewayPayment(string $paymentId, array $notification): void
    {
        $this->db->transaction(function (Transaction $tx) use ($paymentId, $notification) {
            $payment = $tx->get('payments', $paymentId);
            if (! $payment) {
                throw ApiException::notFound('Pembayaran tidak ditemukan.');
            }
            if (($payment['status'] ?? null) === 'PAID') {
                return;
            }

            $session = $this->sessions->findOrFail($payment['sessionId'], $tx, 'Sesi tidak ditemukan.');
            $forceClosed = $session['status'] === Status::SESSION_CLOSED && ! empty($session['forceClosedBy']);
            if (
                ($session['status'] !== Status::SESSION_BILL_REQUESTED && ! $forceClosed)
                || ($session['onlinePaymentId'] ?? null) !== $paymentId
                || ! in_array($session['paymentMethod'] ?? null, ['E_WALLET', 'M_BANKING'], true)
                || ! in_array($payment['status'] ?? null, ['CREATING', 'PENDING'], true)
            ) {
                throw new ApiException(409, 'PAYMENT_NOT_SETTLEABLE', 'Sesi tidak dapat menerima pembayaran ini.');
            }

            $orders = $this->orders->forSession($session['id'], $tx);
            $total = OrderRepository::billTotal($orders);
            if ($total !== (int) $payment['totalAmount']) {
                throw new ApiException(422, 'PAYMENT_AMOUNT_MISMATCH', 'Jumlah pembayaran tidak sesuai dengan tagihan.');
            }

            $now = CarbonImmutable::now();
            $itemCounts = [];
            foreach ($orders as $order) {
                if ($order['orderStatus'] === Status::ORDER_CANCELLED) {
                    continue;
                }
                foreach ($order['orderItems'] as $item) {
                    $itemCounts[$item['menuId']] = ($itemCounts[$item['menuId']] ?? 0) + (int) $item['quantity'];
                }
            }

            $tx->update('payments', $paymentId, [
                'status' => 'PAID',
                'paidAt' => $now,
                'providerTransactionId' => $notification['transaction_id'] ?? null,
                'providerTransactionStatus' => $notification['transaction_status'],
                'fraudStatus' => $notification['fraud_status'] ?? null,
            ]);
            $this->stats->record($tx, $now->format('Y-m-d'), $total, $itemCounts);

            $changes = ['status' => Status::SESSION_CLOSED, 'closedAt' => $now, 'onlinePaymentSettled' => true];
            $tx->update('table_sessions', $session['id'], $changes);
            $table = $this->tables->find($session['tableId'], $tx);
            if ($table && $table['currentSessionId'] === $session['id']) {
                $tx->update('tables', $table['id'], ['currentSessionId' => null]);
            }
        });
    }

    /** Tutup paksa oleh Admin (pelanggan pergi tanpa tagihan). Tidak mencatat pembayaran. */
    public function forceClose(string $sessionId, string $staffId): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($sessionId, $staffId) {
            $session = $this->sessions->findOrFail($sessionId, $tx, 'Sesi tidak ditemukan.');
            $this->assertStatus($session, [Status::SESSION_ACTIVE, Status::SESSION_BILL_REQUESTED], Status::SESSION_CLOSED);
            $table = $this->tables->find($session['tableId'], $tx);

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
            $table = $this->tables->find($fresh['tableId'], $tx);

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

    private function isOverdue(array $session, CarbonImmutable $now): bool
    {
        return $session['expiresAt'] instanceof \DateTimeInterface && $session['expiresAt'] <= $now;
    }

    private function assertStatus(array $session, array $allowed, string $target): void
    {
        if (! in_array($session['status'], $allowed, true)) {
            throw ApiException::invalidTransition($session['status'], $target);
        }
    }
}
