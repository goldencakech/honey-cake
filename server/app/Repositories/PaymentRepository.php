<?php

namespace App\Repositories;

class PaymentRepository extends FirestoreRepository
{
    protected const COLLECTION = 'payments';

    public function firstByProviderOrderId(string $orderId): ?array
    {
        return $this->get($this->query()->where('providerOrderId', '==', $orderId))[0] ?? null;
    }

    /**
     * Pembayaran lunas (status PAID) dalam rentang paidAt. Percobaan Midtrans
     * CREATING/PENDING/FAILED disaring agar tidak masuk laporan.
     *
     * @return list<array>
     */
    public function paidBetween(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return array_values(array_filter(
            $this->get($this->query()->where('paidAt', '>=', $from)->where('paidAt', '<', $to)->orderBy('paidAt', 'desc')),
            fn ($payment) => ($payment['status'] ?? 'PAID') === 'PAID',
        ));
    }
}
