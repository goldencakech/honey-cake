<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateSessionRequest;
use App\Http\Requests\TableRequest;
use App\Repositories\SessionRepository;
use App\Repositories\TableRepository;
use App\Services\TableSessionService;
use App\Support\ApiResponse;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;

class TableController extends Controller
{
    public function __construct(
        private readonly TableRepository $tables,
        private readonly SessionRepository $sessions,
        private readonly TableSessionService $tableSessions,
    ) {}

    /** Daftar meja beserta sesi yang sedang berjalan. */
    public function index(): JsonResponse
    {
        $tables = array_values(array_filter(
            $this->tables->get($this->tables->query()->orderBy('tableNumber')),
            fn ($t) => ! ($t['isDeleted'] ?? false),
        ));

        $sessions = $this->sessions->findMany(array_filter(array_column($tables, 'currentSessionId')));

        return ApiResponse::ok(array_map(function ($table) use ($sessions) {
            $session = $sessions[$table['currentSessionId'] ?? ''] ?? null;
            $table['currentSession'] = $session ? Presenter::session($session) : null;

            return $table;
        }, $tables));
    }

    public function store(TableRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->assertNumberFree($data['tableNumber']);

        $table = $this->tables->create([
            'tableNumber' => $data['tableNumber'],
            'capacity' => $data['capacity'],
            'isActive' => $data['isActive'] ?? true,
            'isDeleted' => false,
            'currentSessionId' => null,
            'createdAt' => now(),
        ]);

        return ApiResponse::created($table);
    }

    public function update(TableRequest $request, string $id): JsonResponse
    {
        $table = $this->findTable($id);
        $data = $request->validated();

        if (isset($data['tableNumber']) && $data['tableNumber'] !== $table['tableNumber']) {
            if ($table['currentSessionId']) {
                throw new ApiException(409, 'SESSION_ALREADY_ACTIVE', 'Nomor meja tidak dapat diubah saat sesi berjalan.');
            }
            $this->assertNumberFree($data['tableNumber']);
        }

        $this->tables->update($id, $data);

        return ApiResponse::ok(array_merge($table, $data));
    }

    public function destroy(string $id): JsonResponse
    {
        $table = $this->findTable($id);
        if ($table['currentSessionId']) {
            throw new ApiException(409, 'SESSION_ALREADY_ACTIVE', 'Meja masih memiliki sesi berjalan.');
        }

        $this->tables->update($id, ['isDeleted' => true, 'isActive' => false]);

        return ApiResponse::noContent();
    }

    public function createSession(CreateSessionRequest $request, string $tableId): JsonResponse
    {
        $result = $this->tableSessions->create(
            $tableId,
            $this->auth($request)->userId,
            $request->validated('requiresFirstOrderApproval'),
        );

        return ApiResponse::created([
            'session' => Presenter::session($result['session']),
            'token' => $result['token'],
            'qrUrl' => $result['qrUrl'],
        ]);
    }

    private function findTable(string $id): array
    {
        $table = $this->tables->find($id);
        if (! $table || ($table['isDeleted'] ?? false)) {
            throw ApiException::notFound('Meja tidak ditemukan.');
        }

        return $table;
    }

    private function assertNumberFree(int $number): void
    {
        $existing = $this->tables->findByNumber($number);
        if ($existing && ! ($existing['isDeleted'] ?? false)) {
            throw ApiException::validation("Meja nomor {$number} sudah ada.", ['tableNumber' => ['Nomor meja sudah dipakai.']]);
        }
    }
}
