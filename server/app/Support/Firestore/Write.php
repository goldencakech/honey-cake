<?php

namespace App\Support\Firestore;

/**
 * Satu operasi tulis dalam commit Firestore (batch / transaksi).
 */
class Write
{
    private function __construct(private readonly array $payload) {}

    /** Membuat dokumen baru, gagal bila dokumen sudah ada. */
    public static function create(string $name, array $data): self
    {
        return new self([
            'update' => ['name' => $name, 'fields' => FirestoreValue::encodeFields(self::withoutId($data))],
            'currentDocument' => ['exists' => false],
        ]);
    }

    /** Menimpa seluruh dokumen (upsert). */
    public static function set(string $name, array $data): self
    {
        return new self([
            'update' => ['name' => $name, 'fields' => FirestoreValue::encodeFields(self::withoutId($data))],
        ]);
    }

    /** Mengubah field tingkat atas tertentu, dokumen harus sudah ada. */
    public static function update(string $name, array $data): self
    {
        $data = self::withoutId($data);

        return new self([
            'update' => ['name' => $name, 'fields' => FirestoreValue::encodeFields($data)],
            'updateMask' => ['fieldPaths' => array_map(fn ($k) => FirestoreValue::fieldPath((string) $k), array_keys($data))],
            'currentDocument' => ['exists' => true],
        ]);
    }

    /**
     * Upsert dengan increment atomik.
     *
     * @param  array  $data  field biasa yang di-set
     * @param  array<string, int>  $increments  fieldPath (sudah di-escape) => besar increment
     */
    public static function increment(string $name, array $data, array $increments): self
    {
        $data = self::withoutId($data);

        return new self([
            'update' => ['name' => $name, 'fields' => FirestoreValue::encodeFields($data)],
            'updateMask' => ['fieldPaths' => array_map(fn ($k) => FirestoreValue::fieldPath((string) $k), array_keys($data))],
            'updateTransforms' => array_map(
                fn ($path, $amount) => ['fieldPath' => $path, 'increment' => FirestoreValue::encode($amount)],
                array_keys($increments),
                array_values($increments),
            ),
        ]);
    }

    public static function delete(string $name): self
    {
        return new self(['delete' => $name]);
    }

    public function toArray(): array
    {
        return $this->payload;
    }

    private static function withoutId(array $data): array
    {
        unset($data['id']);

        return $data;
    }
}
