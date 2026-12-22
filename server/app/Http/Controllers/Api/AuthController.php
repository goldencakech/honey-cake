<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Services\AuthService;
use App\Services\JwtService;
use App\Support\ApiResponse;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly JwtService $jwt,
    ) {}

    #[OA\Post(
        path: '/v1/auth/login',
        operationId: 'authLogin',
        summary: 'Login staff',
        description: 'Autentikasi staff dengan email & password untuk memperoleh Bearer JWT Token.',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'admin@honeycake.local'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', example: 'admin123'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Login berhasil, token JWT dikembalikan',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'accessToken', type: 'string', example: 'eyJhbGciOi...'),
                                new OA\Property(property: 'tokenType', type: 'string', example: 'Bearer'),
                                new OA\Property(property: 'expiresIn', type: 'integer', example: 43200),
                                new OA\Property(property: 'user', type: 'object'),
                            ],
                            type: 'object'
                        ),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Kredensial salah atau akun tidak aktif'),
            new OA\Response(response: 429, description: 'Rate limit login terlampaui'),
        ]
    )]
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

    #[OA\Get(
        path: '/v1/auth/me',
        operationId: 'authMe',
        summary: 'Profil staff yang sedang login',
        description: 'Mengambil informasi user staff berdasarkan token Bearer yang dikirim.',
        security: [['bearerAuth' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Profil berhasil didapatkan',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'object'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Token tidak valid atau kedaluwarsa'),
        ]
    )]
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::ok(Presenter::user($this->auth($request)->user));
    }

    #[OA\Post(
        path: '/v1/auth/logout',
        operationId: 'authLogout',
        summary: 'Logout staff',
        description: 'Mencabut / me-revoke token JWT staff yang sedang aktif.',
        security: [['bearerAuth' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 204, description: 'Berhasil logout'),
            new OA\Response(response: 401, description: 'Token tidak valid'),
        ]
    )]
    public function logout(Request $request): JsonResponse
    {
        $this->authService->revokeTokens($this->auth($request)->userId);

        return ApiResponse::noContent();
    }
}
