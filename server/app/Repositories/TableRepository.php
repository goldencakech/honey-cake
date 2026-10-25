<?php

namespace App\Repositories;

class TableRepository extends FirestoreRepository
{
    protected const COLLECTION = 'tables';

    /** @return list<array> */
    public function allActive(): array
    {
        return $this->get($this->query()->where('isActive', '==', true)->orderBy('tableNumber'));
    }

    public function findByNumber(int $number): ?array
    {
        return $this->get($this->query()->where('tableNumber', '==', $number)->limit(1))[0] ?? null;
    }
}
