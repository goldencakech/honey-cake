<?php

namespace App\Repositories;

use App\Exceptions\ApiException;
use App\Support\Firestore\FirestoreClient;
use App\Support\Firestore\Query;
use App\Support\Firestore\Transaction;

/**
 * Dasar repository: satu collection Firestore, dokumen berupa array.
 */
abstract class FirestoreRepository
{
    protected const COLLECTION = '';

    public function __construct(protected readonly FirestoreClient $db) {}

    public function collection(): string
    {
        return static::COLLECTION;
    }

    public function find(string $id, ?Transaction $tx = null): ?array
    {
        if ($id === '' || str_contains($id, '/')) {
            return null;
        }

        return $tx ? $tx->get(static::COLLECTION, $id) : $this->db->get(static::COLLECTION, $id);
    }

    public function findOrFail(string $id, ?Transaction $tx = null, string $message = 'Data tidak ditemukan.'): array
    {
        return $this->find($id, $tx) ?? throw ApiException::notFound($message);
    }

    /** @return array<string, array> */
    public function findMany(array $ids): array
    {
        return $this->db->getMany(static::COLLECTION, $ids);
    }

    public function create(array $data, ?string $id = null): array
    {
        return $this->db->create(static::COLLECTION, $data, $id);
    }

    public function update(string $id, array $data): void
    {
        $this->db->update(static::COLLECTION, $id, $data);
    }

    public function query(): Query
    {
        return Query::from(static::COLLECTION);
    }

    /** @return list<array> */
    public function get(Query $query): array
    {
        return $this->db->runQuery($query);
    }

    public function count(Query $query): int
    {
        return $this->db->count($query);
    }

    /**
     * Pagination berbasis kursor: cursor = ID dokumen terakhir halaman sebelumnya.
     * Nilai field orderBy dokumen kursor dipakai untuk startAfter, dengan __name__
     * sebagai pemecah seri.
     *
     * @return array{items: list<array>, nextCursor: ?string}
     */
    public function paginate(Query $query, int $limit, ?string $cursor = null): array
    {
        $limit = max(1, min($limit, 100));
        $orders = $query->orders();
        $direction = $orders === [] ? 'asc' : ($orders[array_key_last($orders)]['direction'] === 'DESCENDING' ? 'desc' : 'asc');
        $query->orderBy('__name__', $direction);

        if ($cursor) {
            $cursorDoc = $this->find($cursor) ?? throw ApiException::validation('Cursor tidak valid.');
            $values = array_map(fn ($o) => $cursorDoc[$o['field']] ?? null, $orders);
            $values[] = $this->db->ref(static::COLLECTION, $cursorDoc['id']);
            $query->startAfter($values);
        }

        $items = $this->db->runQuery($query->limit($limit + 1));
        $hasMore = count($items) > $limit;
        $items = array_slice($items, 0, $limit);

        return [
            'items' => $items,
            'nextCursor' => $hasMore ? end($items)['id'] : null,
        ];
    }
}
