<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Repositories\SessionRepository;
use App\Services\AuthService;
use App\Services\JwtService;
use App\Services\TableSessionService;
use App\Support\AuthContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memverifikasi Bearer JWT dan menaruh AuthContext pada atribut request "auth".
 *
 * Pemakaian: jwt (staff atau customer), jwt:staff, jwt:customer.
 */
class JwtAuth
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly AuthService $auth,
        private readonly SessionRepository $sessions,
        private readonly TableSessionService $tableSessions,
    ) {}

    public function handle(Request $request, Closure $next, ?string $type = null): Response
    {
        $token = $request->bearerToken();
        if (! $token) {
            throw ApiException::unauthorized();
        }

        $claims = $this->jwt->decode($token);

        if ($type && $claims['typ'] !== $type) {
            throw ApiException::forbidden($type === 'customer'
                ? 'Endpoint ini khusus pelanggan.'
                : 'Endpoint ini khusus staff.');
        }

        $context = $claims['typ'] === 'staff'
            ? $this->staffContext($claims)
            : $this->customerContext($claims);

        $request->attributes->set('auth', $context);

        return $next($request);
    }

    private function staffContext(array $claims): AuthContext
    {
        $user = $this->auth->cachedUser((string) $claims['sub']);

        if (! $user) {
            throw ApiException::invalidToken();
        }
        if ((int) ($user['tokenVersion'] ?? 1) !== (int) ($claims['tv'] ?? 0)) {
            throw ApiException::invalidToken('Token sudah dicabut. Silakan login kembali.');
        }
        if (! $user['isActive'] || ! $user['role']) {
            throw new ApiException(403, 'ACCOUNT_INACTIVE', 'Akun belum diaktifkan oleh Admin.');
        }

        // Role selalu diambil dari database, bukan dari klaim/body.
        return new AuthContext('staff', userId: $user['id'], role: $user['role'], user: $user);
    }

    private function customerContext(array $claims): AuthContext
    {
        $session = $this->sessions->find((string) ($claims['sid'] ?? ''));
        if (! $session) {
            throw ApiException::invalidToken();
        }

        $session = $this->tableSessions->ensureUsable($session);

        return new AuthContext('customer', sessionId: $session['id'], session: $session);
    }
}
