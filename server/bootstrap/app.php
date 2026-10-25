<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\JwtAuth;
use App\Http\Middleware\RoleGuard;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ApiResponse;
use App\Support\Firestore\FirestoreException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'jwt' => JwtAuth::class,
            'role' => RoleGuard::class,
        ]);
        $middleware->api(append: [SecurityHeaders::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([ApiException::class]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return match (true) {
                $e instanceof ApiException => ApiResponse::error($e->status, $e->errorCode, $e->getMessage(), $e->details),
                $e instanceof ValidationException => ApiResponse::error(422, 'VALIDATION_ERROR', $e->validator->errors()->first(), $e->errors()),
                $e instanceof ThrottleRequestsException => ApiResponse::error(429, 'RATE_LIMITED', 'Terlalu banyak permintaan. Coba lagi sebentar.'),
                $e instanceof NotFoundHttpException => ApiResponse::error(404, 'NOT_FOUND', 'Endpoint tidak ditemukan.'),
                $e instanceof MethodNotAllowedHttpException => ApiResponse::error(405, 'METHOD_NOT_ALLOWED', 'Metode HTTP tidak diizinkan.'),
                $e instanceof FirestoreException => ApiResponse::error(503, 'DATABASE_UNAVAILABLE', config('app.debug') ? $e->getMessage() : 'Database sedang tidak tersedia.'),
                $e instanceof HttpExceptionInterface => ApiResponse::error($e->getStatusCode(), 'HTTP_ERROR', $e->getMessage() ?: 'Permintaan gagal.'),
                default => ApiResponse::error(500, 'INTERNAL_ERROR', config('app.debug') ? $e->getMessage() : 'Terjadi kesalahan pada server.'),
            };
        });
    })->create();
