<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Services\AuthService;
use App\Services\JwtService;
use App\Support\ApiResponse;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly JwtService $jwt,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->authService->register(
            $request->validated('name'),
            $request->validated('email'),
            $request->validated('password'),
        );

        return ApiResponse::created([
            'id' => $user['id'],
            'isActive' => false,
            'message' => 'Akun dibuat. Menunggu aktivasi Admin.',
        ]);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login($request->validated('email'), $request->validated('password'));

        return ApiResponse::ok([
            'accessToken' => $result['token'],
            'tokenType' => 'Bearer',
            'expiresIn' => $this->jwt->staffTtl(),
            'user' => Presenter::user($result['user']),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::ok(Presenter::user($this->auth($request)->user));
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->revokeTokens($this->auth($request)->userId);

        return ApiResponse::noContent();
    }
}
