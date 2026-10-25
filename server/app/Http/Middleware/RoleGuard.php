<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Support\AuthContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi endpoint ke role tertentu. Admin selalu diizinkan.
 * Pemakaian: role:waiter,cashier
 */
class RoleGuard
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        /** @var AuthContext|null $auth */
        $auth = $request->attributes->get('auth');

        if (! $auth || ! $auth->isStaff() || ! $auth->hasRole(...$roles)) {
            throw ApiException::forbidden();
        }

        return $next($request);
    }
}
