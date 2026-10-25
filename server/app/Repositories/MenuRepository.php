<?php

namespace App\Repositories;

use App\Support\Firestore\Query;

class MenuRepository extends FirestoreRepository
{
    protected const COLLECTION = 'menus';

    /**
     * Query daftar menu (FR-003).
     * - q satu kata  : array-contains pada searchKeywords (berisi prefix tiap kata)
     * - q multi-kata : prefix pada nameLower
     */
    public function search(?string $q, ?string $categoryId, ?bool $isAvailable): Query
    {
        $query = $this->query()->where('isDeleted', '==', false);
        $q = $q !== null ? mb_strtolower(trim($q)) : '';

        if ($q !== '' && ! str_contains($q, ' ')) {
            $query->where('searchKeywords', 'array-contains', $q);
        }

        if ($categoryId) {
            $query->where('categoryId', '==', $categoryId);
        }

        if ($isAvailable !== null) {
            $query->where('isAvailable', '==', $isAvailable);
        }

        if ($q !== '' && str_contains($q, ' ')) {
            $query->where('nameLower', '>=', $q)->where('nameLower', '<', $q."\u{f8ff}");
        }

        return $query->orderBy('nameLower');
    }

    /** Prefix (min. 2 huruf) dari setiap kata, mis. "honey cake" -> ho, hon, ..., ca, cak, cake. */
    public static function keywords(string $name): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY);
        $keywords = [];

        foreach ($words as $word) {
            $length = mb_strlen($word);
            for ($i = min(2, $length); $i <= $length; $i++) {
                $keywords[] = mb_substr($word, 0, $i);
            }
        }

        return array_values(array_unique($keywords));
    }
}
