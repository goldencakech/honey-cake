<?php

namespace App\Repositories;

class CategoryRepository extends FirestoreRepository
{
    protected const COLLECTION = 'categories';

    /** @return list<array> */
    public function all(): array
    {
        return $this->get($this->query()->where('isDeleted', '==', false)->orderBy('sortOrder'));
    }
}
