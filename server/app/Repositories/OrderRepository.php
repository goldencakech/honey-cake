<?php

namespace App\Repositories;

use App\Support\Firestore\Transaction;

class OrderRepository extends FirestoreRepository
{
    protected const COLLECTION = 'orders';

    /** @return list<array> pesanan satu sesi, terbaru lebih dulu */
    public function forSession(string $sessionId, ?Transaction $tx = null): array
    {
        $query = $this->query()->where('sessionId', '==', $sessionId)->orderBy('createdAt', 'desc');

        return $tx ? $tx->query($query) : $this->get($query);
    }

    public function countForSession(string $sessionId): int
    {
        return $this->count($this->query()->where('sessionId', '==', $sessionId));
    }

    /** @return list<array> */
    public function between(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return $this->get(
            $this->query()->where('createdAt', '>=', $from)->where('createdAt', '<', $to)->orderBy('createdAt')
        );
    }

    /** Total tagihan: jumlah subtotal pesanan yang tidak dibatalkan. */
    public static function billTotal(array $orders): int
    {
        return array_sum(array_map(
            fn ($o) => $o['orderStatus'] === 'CANCELLED' ? 0 : (int) $o['subtotal'],
            $orders,
        ));
    }
}
