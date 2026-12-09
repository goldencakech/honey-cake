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
    /** Metode pilihan pelanggan yang wajib dibayar lewat Midtrans. */
    public const GATEWAY_METHODS = ['E_WALLET', 'M_BANKING'];

    /** Nilai confirmedBy untuk pembayaran yang dikonfirmasi gateway, bukan staf. */
    public const GATEWAY_STAFF = 'MIDTRANS';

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

    /**
     * Membuat token QR baru untuk sesi berjalan (token lama tidak berlaku).
     * Juga diizinkan saat BILL_REQUESTED agar pelanggan yang kehilangan tab bisa masuk lagi
     * dan melanjutkan pembayaran; pemesanan tetap terkunci oleh OrderService.
     * Pesanan kasir (bungkus/online) tidak punya QR.
     */
    public function rotateToken(string $sessionId): array
    {
        $session = $this->sessions->findOrFail($sessionId, message: 'Sesi tidak ditemukan.');
        $this->assertStatus($session, [Status::SESSION_ACTIVE, Status::SESSION_BILL_REQUESTED], 'QR baru');
        if (self::isCashierOrder($session)) {
            throw new ApiException(409, 'INVALID_TRANSITION', 'Pesanan kasir tidak memiliki QR.');
        }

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

        if ($session['status'] === Status::SESSION_CLOSED && ! self::isPaid($session)) {
            throw new ApiException(410, 'SESSION_FORCE_CLOSED', 'Sesi meja ditutup oleh admin.');
        }
        if (self::isPaid($session)) {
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
            if ($this->hasPendingGatewayPayment($tx, $session)) {
                throw new ApiException(409, 'PAYMENT_PENDING', 'Pembayaran online masih menunggu hasil dari Midtrans.');
            }

            $changes = ['status' => Status::SESSION_ACTIVE, 'paymentMethod' => null, 'billRequestedAt' => null];
            $now = CarbonImmutable::now();
            if ($this->isOverdue($session, $now)) {
                $changes['expiresAt'] = $now->addHours(config('honeycake.session.extend_hours'));
            }
            $tx->update('table_sessions', $sessionId, $changes);

            return array_merge($session, $changes);
        });
    }

    /**
     * Konfirmasi pembayaran manual oleh kasir & tutup sesi (FR-011). Satu transaksi:
     * settle() (payments + shift + daily_stats), sesi CLOSED, kosongkan meja.
     *
     * - Sesi QR pelanggan (dine-in / bungkus mandiri): hanya CASH. E_WALLET/M_BANKING
     *   pilihan pelanggan wajib lunas lewat Midtrans (settleGatewayPayment).
     * - Pesanan kasir (bungkus): pelanggan membayar di depan kasir, sehingga kasir
     *   mengonfirmasi manual dengan metode kasir (CASH/E_WALLET/M_BANKING via EDC/QRIS kasir).
     */
    public function close(string $sessionId, string $staffId, ?string $method = null, ?string $expectedShiftId = null, ?int $expectedTotal = null): array
    {
        return $this->db->transaction(function (Transaction $tx) use ($sessionId, $staffId, $method, $expectedShiftId, $expectedTotal) {
            $session = $this->sessions->findOrFail($sessionId, $tx, 'Sesi tidak ditemukan.');
            $this->assertStatus($session, [Status::SESSION_BILL_REQUESTED], Status::SESSION_CLOSED);

            if (self::isCashierOrder($session)) {
                $method ??= $session['paymentMethod'] ?? 'CASH';
                if (! in_array($method, Status::CASHIER_PAYMENT_METHODS, true)) {
                    throw ApiException::validation('Metode pembayaran tidak valid.', ['paymentMethod' => ['Metode pembayaran tidak valid.']]);
                }
            } else {
                if (($session['paymentMethod'] ?? null) !== 'CASH' || ($method !== null && $method !== 'CASH')) {
                    throw new ApiException(409, 'ONLINE_PAYMENT_REQUIRED', 'Pembayaran online hanya dapat dikonfirmasi oleh Midtrans.');
                }
                $method = 'CASH';
            }

            $orders = $this->orders->forSession($sessionId, $tx);
            $table = $this->sessionTable($session, $tx);
            $now = CarbonImmutable::now();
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
     * Pelunasan dari Midtrans (notifikasi bertanda tangan / refresh status) untuk
     * sesi QR pelanggan yang memilih E_WALLET/M_BANKING. Dicatat lewat settle()
     * yang sama dengan pembayaran kasir sehingga masuk payments (berlabel channel),
     * daily_stats, rekap menu, laporan per channel, dan shift aktif (sebagai non-tunai).
     * Idempoten: notifikasi berulang untuk payment yang sudah PAID diabaikan.
     */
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
            // Pembayaran yang sudah dimulai tetap boleh lunas walau admin menutup paksa sesi.
            $forceClosed = $session['status'] === Status::SESSION_CLOSED && ! empty($session['forceClosedBy']) && empty($session['onlinePaymentSettled']);
            if (
                ($session['status'] !== Status::SESSION_BILL_REQUESTED && ! $forceClosed)
                || ($session['onlinePaymentId'] ?? null) !== $paymentId
                || ! in_array($session['paymentMethod'] ?? null, self::GATEWAY_METHODS, true)
                || ! in_array($payment['status'] ?? null, ['CREATING', 'PENDING'], true)
            ) {
                throw new ApiException(409, 'PAYMENT_NOT_SETTLEABLE', 'Sesi tidak dapat menerima pembayaran ini.');
            }

            $orders = $this->orders->forSession($session['id'], $tx);
            if (OrderRepository::billTotal($orders) !== (int) $payment['totalAmount']) {
                throw new ApiException(422, 'PAYMENT_AMOUNT_MISMATCH', 'Jumlah pembayaran tidak sesuai dengan tagihan.');
            }
            $table = $this->sessionTable($session, $tx);
            $now = CarbonImmutable::now();

            $this->settle($tx, $session, $orders, self::GATEWAY_STAFF, $session['paymentMethod'], null, $now, [
                'gateway' => 'MIDTRANS',
                'providerTransactionId' => $notification['transaction_id'] ?? null,
                'providerTransactionStatus' => $notification['transaction_status'],
                'fraudStatus' => $notification['fraud_status'] ?? null,
            ], gatewayAttempt: $payment);

            $changes = ['status' => Status::SESSION_CLOSED, 'onlinePaymentSettled' => true, 'paymentId' => $paymentId];
            if (! $forceClosed) {
                $changes['closedAt'] = $now;
            }
            $tx->update('table_sessions', $session['id'], $changes);
            if ($table && $table['currentSessionId'] === $session['id']) {
                $tx->update('tables', $table['id'], ['currentSessionId' => null]);
            }
        });
    }

    /**
     * Satu-satunya jalur pencatatan pembayaran lunas di dalam transaksi: shift kasir,
     * dokumen payments (berlabel channel/platform, status PAID), dan agregat
     * daily_stats (total + rekap menu). Dipakai penutupan sesi oleh kasir, pesanan
     * online kasir, dan pelunasan Midtrans.
     *
     * @param  array  $extra  field tambahan payments (mis. komisi platform, data Midtrans)
     * @param  ?array  $gatewayAttempt  dokumen payments Midtrans (CREATING/PENDING) yang sudah ada:
     *                                  diperbarui menjadi PAID, dan shift bersifat opsional.
     */
    public function settle(Transaction $tx, array $session, array $orders, string $staffId, string $method, ?string $expectedShiftId, CarbonImmutable $now, array $extra = [], ?string $paymentId = null, ?array $gatewayAttempt = null): array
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
        // Midtrans bisa lunas kapan saja (juga saat tidak ada shift): masuk shift aktif bila
        // ada, tanpa mewajibkan shift dan tanpa menambah expectedCash (bukan uang laci).
        $shiftId = $gatewayAttempt === null
            ? $this->shifts->recordPayment($tx, $staffId, $method, $total, $expectedShiftId)
            : $this->shifts->recordGatewayPayment($tx, $method, $total);

        $fields = [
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
        ] + $extra;

        if ($gatewayAttempt !== null) {
            $tx->update('payments', $gatewayAttempt['id'], $fields);
            $payment = array_merge($gatewayAttempt, $fields);
        } else {
            $payment = $tx->create('payments', $fields, $paymentId);
        }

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

    /**
     * Sesi sudah lunas: ditutup normal, atau ditutup paksa admin lalu pembayaran
     * Midtrans yang sudah dimulai pelanggan tetap lunas.
     */
    public static function isPaid(array $session): bool
    {
        return $session['status'] === Status::SESSION_CLOSED
            && (empty($session['forceClosedBy']) || ! empty($session['onlinePaymentSettled']));
    }

    /** Ada percobaan Midtrans yang belum final (CREATING/PENDING) untuk sesi ini. */
    public function hasPendingGatewayPayment(Transaction $tx, array $session): bool
    {
        if (empty($session['onlinePaymentId'])) {
            return false;
        }
        $payment = $tx->get('payments', $session['onlinePaymentId']);

        return $payment && in_array($payment['status'] ?? null, ['CREATING', 'PENDING'], true);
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
