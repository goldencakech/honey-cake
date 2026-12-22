<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateSessionRequest;
use App\Http\Requests\TableRequest;
use App\OpenApi\DataResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\PathId;
use App\Repositories\SessionRepository;
use App\Repositories\TableRepository;
use App\Services\TableSessionService;
use App\Support\ApiResponse;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class TableController extends Controller
{
    public function __construct(
        private readonly TableRepository $tables,
        private readonly SessionRepository $sessions,
        private readonly TableSessionService $tableSessions,
    ) {}

    /** Daftar meja beserta sesi yang sedang berjalan. */
    #[OA\Get(
        path: '/v1/tables',
        operationId: 'getTables',
        summary: 'Daftar meja dan sesi yang berjalan',
        description: 'Role: waiter, cashier (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Tables'],
        responses: [
            new DataResponse('TableWithSession', 'Daftar meja', list: true),
            new ErrorResponse(401),
            new ErrorResponse(403),
        ],
    )]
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

    #[OA\Post(
        path: '/v1/tables',
        operationId: 'createTable',
        summary: 'Tambah meja',
        description: 'Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Tables'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['tableNumber', 'capacity'],
            properties: [
                new OA\Property(property: 'tableNumber', type: 'integer', minimum: 1, maximum: 999, example: 5),
                new OA\Property(property: 'capacity', type: 'integer', minimum: 1, maximum: 50, example: 4),
                new OA\Property(property: 'isActive', type: 'boolean', example: true),
            ],
        )),
        responses: [
            new DataResponse('Table', 'Meja dibuat', response: 201),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(422, 'Isian tidak valid atau nomor meja sudah dipakai'),
        ],
    )]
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

    #[OA\Put(
        path: '/v1/tables/{id}',
        operationId: 'updateTable',
        summary: 'Ubah meja',
        description: 'Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Tables'],
        parameters: [
            new PathId('ID meja'),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'tableNumber', type: 'integer', minimum: 1, maximum: 999, example: 5),
                new OA\Property(property: 'capacity', type: 'integer', minimum: 1, maximum: 50, example: 4),
                new OA\Property(property: 'isActive', type: 'boolean', example: true),
            ],
        )),
        responses: [
            new DataResponse('Table', 'Meja diperbarui'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Nomor meja tidak dapat diubah saat sesi berjalan'),
            new ErrorResponse(422),
        ],
    )]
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

    #[OA\Delete(
        path: '/v1/tables/{id}',
        operationId: 'deleteTable',
        summary: 'Hapus meja',
        description: 'Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Tables'],
        parameters: [
            new PathId('ID meja'),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Meja dihapus'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Meja masih memiliki sesi berjalan'),
        ],
    )]
    public function destroy(string $id): JsonResponse
    {
        $table = $this->findTable($id);
        if ($table['currentSessionId']) {
            throw new ApiException(409, 'SESSION_ALREADY_ACTIVE', 'Meja masih memiliki sesi berjalan.');
        }

        $this->tables->update($id, ['isDeleted' => true, 'isActive' => false]);

        return ApiResponse::noContent();
    }

    #[OA\Post(
        path: '/v1/tables/{tableId}/sessions',
        operationId: 'createTableSession',
        summary: 'Buka sesi meja dan buat QR',
        description: 'Token pada hasilnya dipakai pelanggan di POST /v1/sessions/enter. Role: waiter (admin selalu boleh).',
        security: [['bearerAuth' => []]],
        tags: ['Tables'],
        parameters: [
            new PathId('ID meja', 'tableId'),
        ],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'requiresFirstOrderApproval', type: 'boolean', example: false),
            ],
        )),
        responses: [
            new DataResponse('SessionQr', 'Sesi dibuat', response: 201),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Meja masih memiliki sesi berjalan'),
            new ErrorResponse(422),
        ],
    )]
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
