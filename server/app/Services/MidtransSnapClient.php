<?php

namespace App\Services;

use App\Exceptions\ApiException;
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
