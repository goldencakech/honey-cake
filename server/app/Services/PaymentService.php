<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\SessionRepository;
use App\Support\Firestore\FirestoreClient;
use App\Support\Firestore\Transaction;
use App\Support\Status;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class PaymentService
{
    /** Percobaan CREATING yang lebih muda dari ini masih menunggu balasan Midtrans (timeout HTTP 15 detik). */
    private const CREATING_GRACE_SECONDS = 30;

    /** Masa berlaku bawaan halaman Snap; Midtrans tidak mengirim notifikasi saat halaman kedaluwarsa. */
    private const SNAP_PAGE_TTL_HOURS = 24;

    public function __construct(
        private readonly FirestoreClient $db,
        private readonly SessionRepository $sessions,
        private readonly OrderRepository $orders,
        private readonly PaymentRepository $payments,
        private readonly MidtransSnapClient $midtrans,
        private readonly TableSessionService $tableSessions,
        private readonly ShiftService $shifts,
    ) {}

    /**
     * "Pembayaran Online" di layar kasir: untuk bungkus kasir, sesi QR yang memilih tunai,
     * maupun sesi QR yang memilih online. Percobaan lama dicocokkan dulu dengan Midtrans agar
     * yang sudah lunas tidak ditagih lagi dan yang kedaluwarsa bisa diulang.
     */
    public function startForStaff(string $sessionId, string $staffId): array
    {
        try {
            if ($this->refreshForStaff($sessionId)['status'] === 'PAID') {
                return ['status' => 'PAID', 'redirectUrl' => null];
            }
        } catch (ApiException $error) {
            // Midtrans sedang tidak bisa dicek: link yang masih PENDING tetap boleh ditampilkan ulang.
            if ($error->status < 500) {
                throw $error;
            }
        }

        return $this->startOnlinePayment($sessionId, $staffId);
    }

    /**
     * @param  ?string  $staffId  diisi bila dimulai kasir: sesi tanpa metode online dialihkan ke
     *                            E_WALLET (metode semula dikembalikan bila percobaan gagal/dibatalkan).
     */
    public function startOnlinePayment(string $sessionId, ?string $staffId = null): array
    {
        $attempt = $this->db->transaction(function (Transaction $tx) use ($sessionId, $staffId) {
            $session = $this->sessions->findOrFail($sessionId, $tx, 'Sesi tidak ditemukan.');
            $method = $session['paymentMethod'] ?? null;
            $isOnline = in_array($method, TableSessionService::GATEWAY_METHODS, true);
            if ($session['status'] !== Status::SESSION_BILL_REQUESTED || (! $isOnline && $staffId === null)) {
                throw ApiException::invalidTransition($session['status'], 'PAYMENT_PENDING');
            }
            $origin = [];
            if (! $isOnline) {
                // Sama seperti tunai: penjualan yang dimulai kasir harus punya shift.
                $this->shifts->assertActive($tx, $staffId);
                $origin = ['initiatedBy' => $staffId, 'previousMethod' => $method];
                $method = 'E_WALLET';
            }

            $orders = $this->orders->forSession($sessionId, $tx);
            $amount = OrderRepository::billTotal($orders);
            if ($amount <= 0) {
                throw ApiException::validation('Jumlah tagihan harus lebih besar dari nol.');
            }

            $activePaymentId = $session['onlinePaymentId'] ?? null;
            if ($activePaymentId) {
                $activePayment = $this->payments->find($activePaymentId, $tx);
                if ($activePayment && ($activePayment['status'] ?? null) === 'PENDING') {
                    if ((int) $activePayment['totalAmount'] !== $amount) {
                        throw new ApiException(409, 'PAYMENT_AMOUNT_CHANGED', 'Jumlah tagihan berubah. Hubungi kasir.');
                    }
                    if (! empty($activePayment['redirectUrl'])) {
                        return $activePayment;
                    }
                    throw new ApiException(409, 'PAYMENT_IN_PROGRESS', 'Pembayaran sedang disiapkan. Coba beberapa saat lagi.');
                }
                if ($activePayment && ($activePayment['status'] ?? null) === 'CREATING') {
                    // Kasir dan pelanggan bisa menekan bayar bersamaan: jangan membuat dua transaksi.
                    if ($this->isBeingCreated($activePayment)) {
                        throw new ApiException(409, 'PAYMENT_IN_PROGRESS', 'Pembayaran sedang disiapkan. Coba beberapa saat lagi.');
                    }
                    if (! empty($activePayment['initiatedBy'])) {
                        $origin = ['initiatedBy' => $activePayment['initiatedBy'], 'previousMethod' => $activePayment['previousMethod'] ?? null];
                    }
                    $tx->update('payments', $activePaymentId, ['status' => 'FAILED', 'failureReason' => 'superseded']);
                }
            }

            $paymentId = (string) Str::uuid();
            $providerOrderId = 'HC-'.str_replace('-', '', $paymentId);
            $payment = $tx->create('payments', [
                'sessionId' => $sessionId,
                'tableNumber' => $session['tableNumber'],
                'method' => $method,
                'gateway' => 'MIDTRANS',
                'providerOrderId' => $providerOrderId,
                'totalAmount' => $amount,
                'status' => 'CREATING',
                'createdAt' => CarbonImmutable::now(),
                'paidAt' => null,
            ] + $origin, $paymentId);
            $tx->update('table_sessions', $sessionId, ['onlinePaymentId' => $paymentId, 'paymentMethod' => $method]);

            return $payment;
        });

        if (! empty($attempt['redirectUrl'])) {
            return $this->publicAttempt($attempt);
        }

        try {
            $snap = $this->midtrans->createTransaction($attempt['providerOrderId'], (int) $attempt['totalAmount']);
        } catch (\Throwable $error) {
            $this->markAttemptFailed($attempt['id']);
            throw $error;
        }

        $updated = $this->db->transaction(function (Transaction $tx) use ($attempt, $snap) {
            $payment = $this->payments->findOrFail($attempt['id'], $tx);
            if (($payment['status'] ?? null) === 'CREATING') {
                $changes = ['status' => 'PENDING', 'snapToken' => $snap['token'], 'redirectUrl' => $snap['redirectUrl']];
                $tx->update('payments', $payment['id'], $changes);

                return array_merge($payment, $changes);
            }

            return $payment;
        });

        return $this->publicAttempt($updated);
    }

    /**
     * Ringkasan pembayaran online yang sedang berjalan untuk layar staff.
     * Link Midtrans hanya disertakan selama pembayaran masih PENDING.
     */
    public function onlinePaymentSummary(array $session): ?array
    {
        $paymentId = $session['onlinePaymentId'] ?? null;
        if (! $paymentId) {
            return null;
        }

        $payment = $this->payments->find($paymentId);
        if (! $payment) {
            return null;
        }

        $status = $payment['status'] ?? null;

        return [
            'status' => $status,
            'totalAmount' => (int) $payment['totalAmount'],
            'providerOrderId' => $payment['providerOrderId'] ?? null,
            'redirectUrl' => $status === 'PENDING' ? ($payment['redirectUrl'] ?? null) : null,
            'startedByStaff' => ! empty($payment['initiatedBy']),
        ];
    }

    public function handleNotification(array $notification): void
    {
        $signed = $this->midtrans->hasValidSignature($notification);
        $orderId = $notification['order_id'] ?? null;
        $payment = is_string($orderId) && $orderId !== '' ? $this->payments->firstByProviderOrderId($orderId) : null;

        if (! $signed) {
            // Midtrans bisa menandatangani dengan kunci selain Server Key. Isi notifikasi tidak
            // dipercaya; status diambil ulang langsung dari Midtrans.
            if (! $payment) {
                throw new ApiException(401, 'INVALID_PAYMENT_SIGNATURE', 'Tanda tangan notifikasi pembayaran tidak valid.');
            }
            if (! in_array($payment['status'] ?? null, ['CREATING', 'PENDING'], true)) {
                return;
            }
            $this->applyCheckedStatus($payment, $this->midtrans->transactionStatus($payment['providerOrderId']));

            return;
        }

        if (! $payment) {
            throw ApiException::notFound('Pembayaran tidak ditemukan.');
        }

        if (! is_numeric($notification['gross_amount']) || (float) $notification['gross_amount'] !== (float) $payment['totalAmount']) {
            throw new ApiException(422, 'PAYMENT_AMOUNT_MISMATCH', 'Jumlah notifikasi pembayaran tidak sesuai.');
        }

        $this->applyProviderStatus($payment, $notification);
    }

    public function refreshOnlinePayment(string $sessionId): array
    {
        $session = $this->sessions->findOrFail($sessionId, message: 'Sesi tidak ditemukan.');
        $paymentId = $session['onlinePaymentId'] ?? null;
        if (! $paymentId || $session['status'] !== Status::SESSION_BILL_REQUESTED) {
            throw new ApiException(409, 'PAYMENT_NOT_PENDING', 'Tidak ada pembayaran online yang sedang menunggu.');
        }

        $payment = $this->payments->findOrFail($paymentId);
        if (($payment['status'] ?? null) === 'PAID') {
            return ['status' => 'PAID'];
        }
        if (! in_array($payment['status'] ?? null, ['CREATING', 'PENDING'], true)) {
            return ['status' => $payment['status'] ?? 'UNKNOWN'];
        }

        return $this->applyCheckedStatus($payment, $this->midtrans->transactionStatus($payment['providerOrderId']));
    }

    /**
     * Pengecekan status dari layar kasir (dipanggil berkala). Berbeda dari versi pelanggan:
     * sesi yang sudah tertutup oleh notifikasi tetap dijawab, dan halaman Snap yang metodenya
     * belum dipilih dianggap PENDING. NONE = tidak ada percobaan berjalan (gagal/dibatalkan/belum mulai).
     */
    public function refreshForStaff(string $sessionId): array
    {
        $session = $this->sessions->findOrFail($sessionId, message: 'Sesi tidak ditemukan.');
        if (empty($session['onlinePaymentId'])) {
            return ['status' => 'NONE'];
        }
        $payment = $this->payments->findOrFail($session['onlinePaymentId']);
        if (! in_array($payment['status'] ?? null, ['CREATING', 'PENDING'], true)) {
            return ['status' => $payment['status'] ?? 'NONE'];
        }

        $status = $this->midtrans->findTransactionStatus($payment['providerOrderId']);
        if ($status !== null) {
            return $this->applyCheckedStatus($payment, $status);
        }
        if ($payment['createdAt'] < CarbonImmutable::now()->subHours(self::SNAP_PAGE_TTL_HOURS)) {
            $this->markAttemptFailed($payment['id'], 'expire');

            return ['status' => 'FAILED'];
        }

        return ['status' => 'PENDING'];
    }

    /**
     * Kasir membatalkan pembayaran online yang ia mulai (pelanggan ganti ke tunai / batal pesan).
     * Transaksi dimatikan di Midtrans lebih dulu agar link lama tidak bisa dibayar setelah tunai diterima.
     */
    public function cancelForStaff(string $sessionId): array
    {
        $session = $this->sessions->findOrFail($sessionId, message: 'Sesi tidak ditemukan.');
        $payment = empty($session['onlinePaymentId']) ? null : $this->payments->find($session['onlinePaymentId']);
        if (
            $session['status'] !== Status::SESSION_BILL_REQUESTED
            || ! $payment
            || ! in_array($payment['status'] ?? null, ['CREATING', 'PENDING'], true)
        ) {
            throw new ApiException(409, 'PAYMENT_NOT_PENDING', 'Tidak ada pembayaran online yang sedang menunggu.');
        }
        if (empty($payment['initiatedBy'])) {
            throw new ApiException(409, 'ONLINE_PAYMENT_REQUIRED', 'Pembayaran online ini dipilih pelanggan dan tidak bisa dibatalkan kasir.');
        }
        if ($this->isBeingCreated($payment)) {
            throw new ApiException(409, 'PAYMENT_IN_PROGRESS', 'Pembayaran sedang disiapkan. Coba beberapa saat lagi.');
        }

        $status = $this->midtrans->findTransactionStatus($payment['providerOrderId']);
        if ($status !== null) {
            $result = $this->applyCheckedStatus($payment, $status);
            if ($result['status'] !== 'PENDING') {
                return $result;
            }
        }

        $cancelled = $status === null && (empty($payment['snapToken']) || $this->midtrans->cancelSnapToken($payment['snapToken']));
        if (! $cancelled && ! $this->midtrans->cancelTransaction($payment['providerOrderId'])) {
            // Bisa jadi baru saja lunas; bila masih menunggu, percobaan tidak boleh dilepas.
            $result = $this->refreshForStaff($sessionId);
            if ($result['status'] !== 'PENDING') {
                return $result;
            }
            throw new ApiException(409, 'PAYMENT_CANCEL_FAILED', 'Midtrans belum bisa membatalkan pembayaran ini. Coba lagi beberapa saat.');
        }
        $this->markAttemptFailed($payment['id'], 'cancelled_by_staff');

        return ['status' => 'FAILED'];
    }

    /** Percobaan yang permintaan ke Midtrans-nya kemungkinan masih berjalan. */
    private function isBeingCreated(array $payment): bool
    {
        return $payment['status'] === 'CREATING'
            && $payment['createdAt'] > CarbonImmutable::now()->subSeconds(self::CREATING_GRACE_SECONDS);
    }

    /** Mencocokkan jawaban status Midtrans dengan tagihan, lalu menerapkannya. */
    private function applyCheckedStatus(array $payment, array $status): array
    {
        if (
            ($status['order_id'] ?? null) !== $payment['providerOrderId']
            || ! is_numeric($status['gross_amount'] ?? null)
            || (float) $status['gross_amount'] !== (float) $payment['totalAmount']
        ) {
            throw new ApiException(502, 'PAYMENT_STATUS_MISMATCH', 'Data status pembayaran tidak sesuai dengan tagihan.');
        }

        $this->applyProviderStatus($payment, $status);

        $transactionStatus = $status['transaction_status'] ?? '';
        if ($transactionStatus === 'settlement' || ($transactionStatus === 'capture' && ($status['fraud_status'] ?? null) === 'accept')) {
            return ['status' => 'PAID'];
        }
        if (in_array($transactionStatus, ['deny', 'cancel', 'expire', 'failure'], true)) {
            return ['status' => 'FAILED'];
        }

        return ['status' => 'PENDING'];
    }

    private function applyProviderStatus(array $payment, array $notification): void
    {
        $status = $notification['transaction_status'] ?? '';
        $fraudStatus = $notification['fraud_status'] ?? null;

        if ($status === 'settlement' || ($status === 'capture' && $fraudStatus === 'accept')) {
            $this->tableSessions->settleGatewayPayment($payment['id'], $notification);

            return;
        }

        if (in_array($status, ['pending', 'capture'], true)) {
            return;
        }

        if (in_array($status, ['deny', 'cancel', 'expire', 'failure'], true)) {
            $this->markAttemptFailed($payment['id'], $status);
        }
    }

    private function markAttemptFailed(string $paymentId, string $reason = 'provider_error'): void
    {
        $this->db->transaction(function (Transaction $tx) use ($paymentId, $reason) {
            $payment = $this->payments->find($paymentId, $tx);
            if (! $payment || in_array($payment['status'] ?? null, ['PAID', 'FAILED'], true)) {
                return;
            }

            $tx->update('payments', $paymentId, ['status' => 'FAILED', 'failureReason' => $reason]);
            $session = $this->sessions->find($payment['sessionId'], $tx);
            if ($session && ($session['onlinePaymentId'] ?? null) === $paymentId) {
                $changes = ['onlinePaymentId' => null];
                if (! empty($payment['initiatedBy'])) {
                    $changes['paymentMethod'] = $payment['previousMethod'] ?? null;
                }
                $tx->update('table_sessions', $session['id'], $changes);
            }
        });
    }

    private function publicAttempt(array $payment): array
    {
        return [
            'status' => $payment['status'],
            'redirectUrl' => $payment['redirectUrl'] ?? null,
        ];
    }
}
