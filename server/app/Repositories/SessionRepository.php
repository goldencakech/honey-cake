<?php

namespace App\Repositories;

class SessionRepository extends FirestoreRepository
{
    protected const COLLECTION = 'table_sessions';

    public function findByTokenHash(string $hash): ?array
    {
        return $this->get($this->query()->where('tokenHash', '==', $hash)->limit(1))[0] ?? null;
    }

    /** @return list<array> sesi ACTIVE yang expiresAt-nya sudah lewat */
    public function overdueActive(\DateTimeInterface $now): array
    {
        return $this->get(
            $this->query()
                ->where('status', '==', 'ACTIVE')
                ->where('expiresAt', '<', $now)
                ->orderBy('expiresAt')
                ->limit(200)
        );
    }
}
