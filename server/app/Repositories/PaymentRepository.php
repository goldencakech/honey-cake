<?php

namespace App\Repositories;

class PaymentRepository extends FirestoreRepository
{
    protected const COLLECTION = 'payments';

    public function firstByProviderOrderId(string $orderId): ?array
    {
        return $this->get($this->query()->where('providerOrderId', '==', $orderId))[0] ?? null;
    }

    /** @return list<array> */
    public function paidBetween(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return $this->get(
            $this->query()->where('paidAt', '>=', $from)->where('paidAt', '<', $to)->orderBy('paidAt', 'desc')
        );
    }
}
