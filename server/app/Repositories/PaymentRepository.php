<?php

namespace App\Repositories;

class PaymentRepository extends FirestoreRepository
{
    protected const COLLECTION = 'payments';

    /** @return list<array> */
    public function paidBetween(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return $this->get(
            $this->query()->where('paidAt', '>=', $from)->where('paidAt', '<', $to)->orderBy('paidAt', 'desc')
        );
    }
}
