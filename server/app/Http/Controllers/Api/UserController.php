<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\UserStoreRequest;
use App\Http\Requests\UserUpdateRequest;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Support\ApiResponse;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AuthService $authService,
    ) {}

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

    public function show(string $id): JsonResponse
    {
        return ApiResponse::ok(Presenter::user($this->users->findOrFail($id, message: 'Akun tidak ditemukan.')));
    }

    public function store(UserStoreRequest $request): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::created(Presenter::user(
            $this->authService->createActive($data['name'], $data['email'], $data['password'], $data['role'])
        ));
    }

    public function update(UserUpdateRequest $request, string $id): JsonResponse
    {
        $changes = $request->validated();

        if ($id === $this->auth($request)->userId && (($changes['isActive'] ?? true) === false || (isset($changes['role']) && $changes['role'] !== 'admin'))) {
            throw new ApiException(409, 'INVALID_TRANSITION', 'Admin tidak dapat menonaktifkan atau menurunkan role akunnya sendiri.');
        }

        return ApiResponse::ok(Presenter::user($this->authService->updateUser($id, $changes)));
    }
}
