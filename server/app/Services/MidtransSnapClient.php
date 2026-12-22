<?php

namespace App\Services;

use App\Exceptions\ApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class MidtransSnapClient
{
    public function createTransaction(string $orderId, int $amount): array
    {
        $serverKey = config('services.midtrans.server_key');
        if (! is_string($serverKey) || $serverKey === '') {
            throw new ApiException(503, 'PAYMENT_UNAVAILABLE', 'Pembayaran online belum dikonfigurasi.');
        }

        $baseUrl = config('services.midtrans.is_production')
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';

        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->asJson()
            ->timeout(15)
            ->when(
                config('services.midtrans.notification_url'),
                fn ($request, $url) => $request->withHeaders(['X-Override-Notification' => $url]),
            )
            ->post($baseUrl.'/snap/v1/transactions', [
                'transaction_details' => [
                    'order_id' => $orderId,
                    'gross_amount' => $amount,
                ],
                'item_details' => [[
                    'id' => 'honeycake-bill',
                    'price' => $amount,
                    'quantity' => 1,
                    'name' => 'HoneyCake bill',
                ]],
                'callbacks' => [
                    'finish' => config('honeycake.customer_app_url').'/bill?payment=return',
                    // Tombol kembali di halaman yang dibatalkan/gagal; tanpa ini Midtrans memakai alamat bawaan dashboard.
                    'error' => config('honeycake.customer_app_url').'/bill?payment=return&result=failed',
                ],
            ]);

        if (! $response->successful() || ! $response->json('token') || ! $response->json('redirect_url')) {
            report(new \RuntimeException('Midtrans Snap transaction creation failed: HTTP '.$response->status()));
            throw new ApiException(502, 'PAYMENT_PROVIDER_ERROR', 'Tidak dapat memulai pembayaran. Silakan coba lagi.');
        }

        return [
            'token' => $response->json('token'),
            'redirectUrl' => $response->json('redirect_url'),
        ];
    }

    public function transactionStatus(string $orderId): array
    {
        $serverKey = config('services.midtrans.server_key');
        if (! is_string($serverKey) || $serverKey === '') {
            throw new ApiException(503, 'PAYMENT_UNAVAILABLE', 'Pembayaran online belum dikonfigurasi.');
        }

        $baseUrl = config('services.midtrans.is_production')
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';

        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->timeout(15)
            ->get($baseUrl.'/v2/'.rawurlencode($orderId).'/status');

        if (! $response->successful() || ! is_array($response->json())) {
            report(new \RuntimeException('Midtrans transaction status check failed: HTTP '.$response->status()));
            throw new ApiException(502, 'PAYMENT_STATUS_UNAVAILABLE', 'Status pembayaran belum dapat diperiksa.');
        }

        return $response->json();
    }

    /**
     * Status transaksi untuk layar kasir. Midtrans membalas 404 selama pelanggan belum
     * memilih metode di halaman Snap: itu bukan kegagalan, jadi dikembalikan sebagai null.
     */
    public function findTransactionStatus(string $orderId): ?array
    {
        try {
            $response = $this->http()->get($this->coreUrl($orderId, 'status'));
        } catch (ConnectionException) {
            throw new ApiException(502, 'PAYMENT_STATUS_UNAVAILABLE', 'Status pembayaran belum dapat diperiksa.');
        }
        if ($response->status() === 404 || (string) $response->json('status_code') === '404') {
            return null;
        }
        if (! $response->successful() || ! is_array($response->json())) {
            report(new \RuntimeException('Midtrans transaction status check failed: HTTP '.$response->status()));
            throw new ApiException(502, 'PAYMENT_STATUS_UNAVAILABLE', 'Status pembayaran belum dapat diperiksa.');
        }

        return $response->json();
    }

    /** Membatalkan transaksi yang metodenya sudah dipilih (pending). False bila Midtrans menolak. */
    public function cancelTransaction(string $orderId): bool
    {
        $response = $this->postWithoutBody($this->coreUrl($orderId, 'cancel'));

        return $response->successful() && (string) $response->json('status_code') === '200';
    }

    /**
     * Mematikan halaman Snap yang metodenya belum dipilih, sehingga link/QR tidak bisa dibayar lagi.
     * False bila Midtrans menolak, mis. pelanggan baru saja memilih metode.
     */
    public function cancelSnapToken(string $token): bool
    {
        $baseUrl = config('services.midtrans.is_production')
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';
        $response = $this->postWithoutBody($baseUrl.'/snap/v1/transactions/'.rawurlencode($token).'/cancel');
        if ($response->successful()) {
            return true;
        }
        $errors = strtolower(implode(' ', (array) $response->json('error_messages')));

        // Halaman yang memang sudah mati sama aman dengan yang baru dibatalkan.
        return str_contains($errors, 'already canceled') || str_contains($errors, 'not found') || str_contains($errors, 'expired');
    }

    /** post() biasa mengirim "[]" bila tanpa data, dan Core API Midtrans membalasnya dengan HTTP 500. */
    private function postWithoutBody(string $url): Response
    {
        return $this->http()->withBody('', 'application/json')->post($url);
    }

    private function http(): PendingRequest
    {
        $serverKey = config('services.midtrans.server_key');
        if (! is_string($serverKey) || $serverKey === '') {
            throw new ApiException(503, 'PAYMENT_UNAVAILABLE', 'Pembayaran online belum dikonfigurasi.');
        }

        return Http::withBasicAuth($serverKey, '')->acceptJson()->asJson()->timeout(15);
    }

    private function coreUrl(string $orderId, string $action): string
    {
        $baseUrl = config('services.midtrans.is_production')
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';

        return $baseUrl.'/v2/'.rawurlencode($orderId).'/'.$action;
    }

    public function hasValidSignature(array $notification): bool
    {
        $serverKey = config('services.midtrans.server_key');
        foreach (['order_id', 'status_code', 'gross_amount', 'signature_key'] as $field) {
            if (! isset($notification[$field]) || ! is_string($notification[$field])) {
                return false;
            }
        }
        if (! is_string($serverKey) || $serverKey === '') {
            return false;
        }

        $signature = hash('sha512', $notification['order_id'].$notification['status_code'].$notification['gross_amount'].$serverKey);

        return hash_equals($signature, $notification['signature_key']);
    }
}
