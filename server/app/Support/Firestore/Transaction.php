<?php

namespace App\Support\Firestore;

/**
 * Konteks transaksi: pembacaan memakai ID transaksi, penulisan ditampung
 * lalu dikirim sekaligus saat commit oleh FirestoreClient::transaction().
 */
class Transaction
{
    /** @var list<Write> */
    private array $writes = [];

    public function __construct(
        private readonly FirestoreClient $client,
        public readonly string $id,
    ) {}

    public function get(string $collection, string $id): ?array
    {
        return $this->client->get($collection, $id, $this->id);
    }

    public function getMany(string $collection, array $ids): array
    {
        return $this->client->getMany($collection, $ids, $this->id);
    }

    /** @return list<array> */
    public function query(Query $query): array
    {
        return $this->client->runQuery($query, $this->id);
    }

    public function create(string $collection, array $data, ?string $id = null): array
    {
        $id ??= FirestoreClient::newId();
        $this->writes[] = Write::create($this->client->documentName($collection, $id), $data);

        return ['id' => $id] + $data;
    }

    public function set(string $collection, string $id, array $data): void
    {
        $this->writes[] = Write::set($this->client->documentName($collection, $id), $data);
    }

    public function update(string $collection, string $id, array $data): void
    {
        $this->writes[] = Write::update($this->client->documentName($collection, $id), $data);
    }

    /** @param array<string, int> $increments */
    public function increment(string $collection, string $id, array $data, array $increments): void
    {
        $this->writes[] = Write::increment($this->client->documentName($collection, $id), $data, $increments);
    }

    public function delete(string $collection, string $id): void
    {
        $this->writes[] = Write::delete($this->client->documentName($collection, $id));
    }

    /** @return list<Write> */
    public function writes(): array
    {
        return $this->writes;
    }
}
