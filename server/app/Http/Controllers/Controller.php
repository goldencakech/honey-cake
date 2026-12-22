<?php

namespace App\Http\Controllers;

use App\Support\AuthContext;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'HoneyCake REST API',
    description: 'Dokumentasi REST API HoneyCake PWEB'
)]
#[OA\Server(
    url: '/api',
    description: 'Server ini'
)]
#[OA\Server(
    url: 'http://localhost:8000/api',
    description: 'Local Development Server'
)]
#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'JWT',
    description: 'accessToken staff dari POST /v1/auth/login (tempel tokennya saja)'
)]
#[OA\SecurityScheme(
    securityScheme: 'customerAuth',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'JWT',
    description: 'accessToken pelanggan dari POST /v1/sessions/enter'
)]
abstract class Controller
{
    protected function auth(Request $request): AuthContext
    {
        return $request->attributes->get('auth');
    }

    protected function limit(Request $request, int $default = 20): int
    {
        return max(1, min((int) $request->query('limit', $default), 100));
    }

    protected function cursor(Request $request): ?string
    {
        $cursor = $request->query('cursor');

        return is_string($cursor) && $cursor !== '' ? $cursor : null;
    }

    protected function boolQuery(Request $request, string $key): ?bool
    {
        if (! $request->has($key) || $request->query($key) === '') {
            return null;
        }

        return filter_var($request->query($key), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }
}
