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
    public function __construct(
        private readonly FirestoreClient $db,
        private readonly SessionRepository $sessions,
        private readonly OrderRepository $orders,
        private readonly PaymentRepository $payments,
        private readonly MidtransSnapClient $midtrans,
        private readonly TableSessionService $tableSessions,
    ) {}

    public function startOnlinePayment(string $sessionId): array
    {
        $attempt = $this->db->transaction(function (Transaction $tx) use ($sessionId) {
            $session = $this->sessions->findOrFail($sessionId, $tx, 'Sesi tidak ditemukan.');
            if ($session['status'] !== Status::SESSION_BILL_REQUESTED || ! in_array($session['paymentMethod'] ?? null, ['E_WALLET', 'M_BANKING'], true)) {
                throw ApiException::invalidTransition($session['status'], 'PAYMENT_PENDING');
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
            }

            $paymentId = (string) Str::uuid();
            $providerOrderId = 'HC-'.str_replace('-', '', $paymentId);
            $payment = $tx->create('payments', [
                'sessionId' => $sessionId,
                'tableNumber' => $session['tableNumber'],
                'method' => $session['paymentMethod'],
                'gateway' => 'MIDTRANS',
                'providerOrderId' => $providerOrderId,
                'totalAmount' => $amount,
                'status' => 'CREATING',
                'createdAt' => CarbonImmutable::now(),
                'paidAt' => null,
            ], $paymentId);
            $tx->update('table_sessions', $sessionId, ['onlinePaymentId' => $paymentId]);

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
            $this->applyProviderStatus($payment, $this->verifiedStatus($payment));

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

        $status = $this->verifiedStatus($payment);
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

    /** Status transaksi langsung dari Midtrans, dicocokkan dengan tagihan. */
    private function verifiedStatus(array $payment): array
    {
        $status = $this->midtrans->transactionStatus($payment['providerOrderId']);
        if (
            ($status['order_id'] ?? null) !== $payment['providerOrderId']
            || ! is_numeric($status['gross_amount'] ?? null)
            || (float) $status['gross_amount'] !== (float) $payment['totalAmount']
        ) {
            throw new ApiException(502, 'PAYMENT_STATUS_MISMATCH', 'Data status pembayaran tidak sesuai dengan tagihan.');
        }

        return $status;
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
                $tx->update('table_sessions', $session['id'], ['onlinePaymentId' => null]);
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
