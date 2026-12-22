<?php

namespace App\Support\Firestore;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use stdClass;

/**
 * Klien Firestore berbasis REST API (tanpa ekstensi gRPC).
 *
 * Dokumen dikembalikan sebagai array asosiatif dengan kunci "id".
 */
class FirestoreClient
{
    private const SCOPE = 'https://www.googleapis.com/auth/datastore';

    public function __construct(
        private readonly string $projectId,
        private readonly string $database = '(default)',
        private readonly ?string $emulatorHost = null,
        /** Path file JSON service account, isi JSON-nya langsung, atau JSON yang di-base64. */
        private readonly ?string $credentials = null,
        private readonly int $timeout = 10,
    ) {}

    public static function fromConfig(): self
    {
        $config = config('honeycake.firestore');

        return new self(
            projectId: $config['project_id'],
            database: $config['database'],
            emulatorHost: $config['emulator_host'] ?: null,
            credentials: $config['credentials'] ?: null,
            timeout: $config['timeout'],
        );
    }

    public function isEmulator(): bool
    {
        return $this->emulatorHost !== null;
    }

    public function databasePath(): string
    {
        return "projects/{$this->projectId}/databases/{$this->database}";
    }

    public function documentsPath(): string
    {
        return $this->databasePath().'/documents';
    }

    public function documentName(string $collection, string $id): string
    {
        return $this->documentsPath()."/{$collection}/{$id}";
    }

    public function ref(string $collection, string $id): DocumentRef
    {
        return new DocumentRef($this->documentName($collection, $id));
    }

    /** ID acak 20 karakter seperti auto-ID Firestore. */
    public static function newId(): string
    {
        return Str::random(20);
    }

    // ------------------------------------------------------------------
    // Operasi dokumen
    // ------------------------------------------------------------------

    public function get(string $collection, string $id, ?string $transaction = null): ?array
    {
        // GET dokumen dengan parameter transaction menggantung di emulator,
        // jadi pembacaan transaksional memakai batchGet.
        if ($transaction) {
            return $this->getMany($collection, [$id], $transaction)[$id] ?? null;
        }

        $response = $this->http()->get($this->url("/{$collection}/".rawurlencode($id)));

        if ($response->status() === 404) {
            return null;
        }

        return $this->parseDocument($this->ensureOk($response)->json());
    }

    /** @param list<string> $ids @return array<string, array> dokumen yang ditemukan, dikunci per id */
    public function getMany(string $collection, array $ids, ?string $transaction = null): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }

        $body = ['documents' => array_map(fn ($id) => $this->documentName($collection, $id), $ids)];
        if ($transaction) {
            $body['transaction'] = $transaction;
        }

        $response = $this->ensureOk($this->http()->post($this->url(':batchGet'), $body));

        $found = [];
        foreach ($response->json() as $entry) {
            if (isset($entry['found'])) {
                $doc = $this->parseDocument($entry['found']);
                $found[$doc['id']] = $doc;
            }
        }

        return $found;
    }

    public function create(string $collection, array $data, ?string $id = null): array
    {
        $id ??= self::newId();
        $this->commit([Write::create($this->documentName($collection, $id), $data)]);

        return ['id' => $id] + $data;
    }

    public function set(string $collection, string $id, array $data): void
    {
        $this->commit([Write::set($this->documentName($collection, $id), $data)]);
    }

    public function update(string $collection, string $id, array $data): void
    {
        $this->commit([Write::update($this->documentName($collection, $id), $data)]);
    }

    public function delete(string $collection, string $id): void
    {
        $this->commit([Write::delete($this->documentName($collection, $id))]);
    }

    // ------------------------------------------------------------------
    // Query
    // ------------------------------------------------------------------

    /** @return list<array> */
    public function runQuery(Query $query, ?string $transaction = null): array
    {
        $body = ['structuredQuery' => $query->toArray()];
        if ($transaction) {
            $body['transaction'] = $transaction;
        }

        $response = $this->ensureOk($this->http()->post($this->url(':runQuery'), $body));

        $docs = [];
        foreach ($response->json() as $row) {
            if (isset($row['document'])) {
                $docs[] = $this->parseDocument($row['document']);
            }
        }

        return $docs;
    }

    public function count(Query $query): int
    {
        $body = ['structuredAggregationQuery' => [
            'structuredQuery' => $query->toArray(),
            'aggregations' => [['alias' => 'total', 'count' => new stdClass]],
        ]];

        $response = $this->ensureOk($this->http()->post($this->url(':runAggregationQuery'), $body));

        foreach ($response->json() as $row) {
            if (isset($row['result']['aggregateFields']['total'])) {
                return (int) FirestoreValue::decode($row['result']['aggregateFields']['total']);
            }
        }

        return 0;
    }

    // ------------------------------------------------------------------
    // Transaksi
    // ------------------------------------------------------------------

    public function beginTransaction(bool $readOnly = false): string
    {
        $options = $readOnly ? ['readOnly' => new stdClass] : ['readWrite' => new stdClass];
        $response = $this->ensureOk($this->http()->post(
            "{$this->baseUrl()}/{$this->databasePath()}/documents:beginTransaction",
            ['options' => $options],
        ));

        return $response->json('transaction');
    }

    /** @param list<Write> $writes */
    public function commit(array $writes, ?string $transaction = null): void
    {
        $body = ['writes' => array_map(fn (Write $w) => $w->toArray(), $writes)];
        if ($transaction) {
            $body['transaction'] = $transaction;
        }

        $this->ensureOk($this->http()->post("{$this->baseUrl()}/{$this->databasePath()}/documents:commit", $body));
    }

    public function rollback(string $transaction): void
    {
        $this->http()->post("{$this->baseUrl()}/{$this->databasePath()}/documents:rollback", ['transaction' => $transaction]);
    }

    /**
     * Menjalankan callback dalam transaksi Firestore. Diulang bila server
     * mengembalikan ABORTED (konflik penulisan bersamaan).
     *
     * @template T
     *
     * @param  callable(Transaction): T  $callback
     * @return T
     */
    public function transaction(callable $callback, int $attempts = 5): mixed
    {
        while (true) {
            $txId = $this->beginTransaction();
            $tx = new Transaction($this, $txId);

            try {
                $result = $callback($tx);
                $this->commit($tx->writes(), $txId);

                return $result;
            } catch (FirestoreException $e) {
                if ($e->isAborted() && --$attempts > 0) {
                    usleep(random_int(50_000, 150_000));

                    continue;
                }
                $this->rollback($txId);
                throw $e;
            } catch (\Throwable $e) {
                $this->rollback($txId);
                throw $e;
            }
        }
    }

    // ------------------------------------------------------------------
    // Emulator
    // ------------------------------------------------------------------

    /** Menghapus seluruh data (hanya untuk emulator). */
    public function resetEmulator(): void
    {
        if (! $this->isEmulator()) {
            throw new FirestoreException('resetEmulator hanya boleh dipakai pada Firestore Emulator.');
        }

        $this->ensureOk(Http::timeout($this->timeout)->delete(
            "http://{$this->emulatorHost}/emulator/v1/projects/{$this->projectId}/databases/{$this->database}/documents",
        ));
    }

    // ------------------------------------------------------------------
    // Internal
    // ------------------------------------------------------------------

    public function parseDocument(array $doc): array
    {
        $id = substr($doc['name'], strrpos($doc['name'], '/') + 1);

        return ['id' => $id] + FirestoreValue::decodeFields($doc['fields'] ?? []);
    }

    private function baseUrl(): string
    {
        return $this->isEmulator()
            ? "http://{$this->emulatorHost}/v1"
            : 'https://firestore.googleapis.com/v1';
    }

    private function url(string $suffix): string
    {
        return "{$this->baseUrl()}/{$this->documentsPath()}{$suffix}";
    }

    private function http(): PendingRequest
    {
        return Http::timeout($this->timeout)
            ->acceptJson()
            ->withToken($this->accessToken());
    }

    private function accessToken(): string
    {
        if ($this->isEmulator()) {
            return 'owner';
        }

        $keyFile = $this->resolveCredentials();

        return Cache::remember('firestore.access_token', now()->addMinutes(50), function () use ($keyFile) {
            $credentials = new ServiceAccountCredentials(self::SCOPE, $keyFile);
            $token = $credentials->fetchAuthToken();

            return $token['access_token'] ?? throw new FirestoreException('Gagal memperoleh access token Firestore.');
        });
    }

    /**
     * FIREBASE_CREDENTIALS boleh berupa path file (lokal), isi JSON langsung,
     * atau JSON yang di-base64 (hosting tanpa file system, mis. Vercel).
     *
     * @return string|array<string, mixed> path file atau isi key service account
     */
    private function resolveCredentials(): string|array
    {
        $value = trim((string) $this->credentials);

        if ($value === '') {
            throw new FirestoreException('FIREBASE_CREDENTIALS belum diatur.');
        }

        if (! str_starts_with($value, '{')) {
            if (is_file($value)) {
                return $value;
            }

            $decoded = base64_decode($value, true);
            if ($decoded === false || ! str_starts_with(ltrim($decoded), '{')) {
                throw new FirestoreException('FIREBASE_CREDENTIALS bukan path file yang ada, JSON, atau JSON base64.');
            }
            $value = $decoded;
        }

        $json = json_decode($value, true);
        if (! is_array($json) || ! isset($json['client_email'], $json['private_key'])) {
            throw new FirestoreException('FIREBASE_CREDENTIALS bukan JSON service account yang valid.');
        }

        return $json;
    }

    private function ensureOk(Response $response): Response
    {
        if ($response->successful()) {
            return $response;
        }

        $error = $response->json('error') ?? $response->json('0.error') ?? [];

        throw new FirestoreException(
            $error['message'] ?? 'Firestore request gagal: HTTP '.$response->status(),
            $response->status(),
            $error['status'] ?? null,
        );
    }
}
