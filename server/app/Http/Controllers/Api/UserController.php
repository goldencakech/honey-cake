<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Requests\UserStoreRequest;
use App\Http\Requests\UserUpdateRequest;
use App\OpenApi\DataResponse;
use App\OpenApi\ErrorResponse;
use App\OpenApi\PathId;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Support\ApiResponse;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class UserController extends Controller
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AuthService $authService,
    ) {}

    #[OA\Get(
        path: '/v1/users',
        operationId: 'getUsers',
        summary: 'Daftar akun staff',
        description: 'Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Users'],
        parameters: [
            new OA\Parameter(name: 'isActive', in: 'query', description: 'Saring akun aktif atau nonaktif', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'limit', in: 'query', description: 'Jumlah data per halaman', required: false, schema: new OA\Schema(type: 'integer', default: 50, minimum: 1, maximum: 100)),
            new OA\Parameter(name: 'cursor', in: 'query', description: 'meta.nextCursor dari halaman sebelumnya', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new DataResponse('User', 'Daftar akun', paged: true),
            new ErrorResponse(401),
            new ErrorResponse(403),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $query = $this->users->query();
        $active = $this->boolQuery($request, 'isActive');
        if ($active !== null) {
            $query->where('isActive', '==', $active);
        }
        $query->orderBy('createdAt', 'desc');

        return ApiResponse::page(
            $this->users->paginate($query, $this->limit($request, 50), $this->cursor($request)),
            Presenter::user(...),
        );
    }

    #[OA\Get(
        path: '/v1/users/{id}',
        operationId: 'getUser',
        summary: 'Detail akun staff',
        description: 'Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Users'],
        parameters: [
            new PathId('ID akun'),
        ],
        responses: [
            new DataResponse('User', 'Detail akun'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
        ],
    )]
    public function show(string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::user($this->users->findOrFail($id, message: 'Akun tidak ditemukan.')));
    }

    #[OA\Post(
        path: '/v1/users',
        operationId: 'createUser',
        summary: 'Buat akun staff aktif',
        description: 'Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Users'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['name', 'email', 'password', 'role'],
            properties: [
                new OA\Property(property: 'name', type: 'string', minLength: 2, maxLength: 80, example: 'Budi'),
                new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 120),
                new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8, description: 'Harus ada huruf dan angka'),
                new OA\Property(property: 'role', type: 'string', enum: ['admin', 'waiter', 'cashier', 'kitchen']),
            ],
        )),
        responses: [
            new DataResponse('User', 'Akun dibuat', response: 201),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(409, 'Email sudah terdaftar'),
            new ErrorResponse(422),
        ],
    )]
    public function store(UserStoreRequest $request): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::created(Presenter::user(
            $this->authService->createActive($data['name'], $data['email'], $data['password'], $data['role'])
        ));
    }

    #[OA\Patch(
        path: '/v1/users/{id}',
        operationId: 'updateUser',
        summary: 'Ubah nama, email, role, atau status akun',
        description: 'Email baru dipakai untuk login berikutnya. Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Users'],
        parameters: [
            new PathId('ID akun'),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'name', type: 'string', minLength: 2, maxLength: 80),
                new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 120),
                new OA\Property(property: 'role', type: 'string', enum: ['admin', 'waiter', 'cashier', 'kitchen'], nullable: true),
                new OA\Property(property: 'isActive', type: 'boolean'),
            ],
        )),
        responses: [
            new DataResponse('User', 'Akun diperbarui'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(409, 'Email sudah terdaftar, atau Admin menonaktifkan/menurunkan role akunnya sendiri'),
            new ErrorResponse(422),
        ],
    )]
    public function update(UserUpdateRequest $request, string $id): JsonResponse
    {
        $changes = $request->validated();

        if ($id === $this->auth($request)->userId && (($changes['isActive'] ?? true) === false || (isset($changes['role']) && $changes['role'] !== 'admin'))) {
            throw new ApiException(409, 'INVALID_TRANSITION', 'Admin tidak dapat menonaktifkan atau menurunkan role akunnya sendiri.');
        }

        return ApiResponse::ok(Presenter::user($this->authService->updateUser($id, $changes)));
    }

    #[OA\Post(
        path: '/v1/users/{id}/reset-password',
        operationId: 'resetUserPassword',
        summary: 'Reset password akun staff',
        description: 'Mengganti password dan mengeluarkan akun dari semua perangkat. Role: admin.',
        security: [['bearerAuth' => []]],
        tags: ['Users'],
        parameters: [
            new PathId('ID akun'),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['password'],
            properties: [
                new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8, description: 'Harus ada huruf dan angka'),
            ],
        )),
        responses: [
            new DataResponse('User', 'Password diganti'),
            new ErrorResponse(401),
            new ErrorResponse(403),
            new ErrorResponse(404),
            new ErrorResponse(422),
        ],
    )]
    public function resetPassword(ResetPasswordRequest $request, string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::user($this->authService->resetPassword($id, $request->validated('password'))));
    }
}
