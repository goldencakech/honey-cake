<?php

namespace App\Services;

use App\Exceptions\ApiException;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;
use Throwable;

/**
 * Penerbitan & verifikasi JWT HS256. Algoritma dikunci di server melalui
 * objek Key sehingga token "alg: none" atau algoritma lain ditolak.
 */
class JwtService
{
    private const ALGORITHM = 'HS256';

    public function __construct(
        private readonly string $secret,
        private readonly string $issuer,
        private readonly int $staffTtl,
    ) {
        if (strlen($secret) < 32) {
            throw new RuntimeException('JWT_SECRET minimal 32 karakter.');
        }
    }

    public static function fromConfig(): self
    {
        $config = config('honeycake.jwt');

        return new self((string) $config['secret'], $config['issuer'], $config['staff_ttl']);
    }

    public function staffTtl(): int
    {
        return $this->staffTtl;
    }

    public function issueStaffToken(array $user): string
    {
        $now = time();

        return JWT::encode([
            'iss' => $this->issuer,
            'sub' => $user['id'],
            'typ' => 'staff',
            'role' => $user['role'],
            'tv' => (int) ($user['tokenVersion'] ?? 1),
            'iat' => $now,
            'exp' => $now + $this->staffTtl,
        ], $this->secret, self::ALGORITHM);
    }

    public function issueCustomerToken(array $session, int $expiresAt): string
    {
        return JWT::encode([
            'iss' => $this->issuer,
            'sub' => $session['tableNumber'] === null ? 'takeaway:'.$session['id'] : 'table:'.$session['tableNumber'],
            'typ' => 'customer',
            'sid' => $session['id'],
            'tbl' => $session['tableNumber'],
            'iat' => time(),
            'exp' => $expiresAt,
        ], $this->secret, self::ALGORITHM);
    }

    /** @return array<string, mixed> klaim token */
    public function decode(string $token): array
    {
        try {
            $claims = (array) JWT::decode($token, new Key($this->secret, self::ALGORITHM));
        } catch (ExpiredException) {
            throw ApiException::invalidToken('Token sudah kedaluwarsa.');
        } catch (Throwable) {
            throw ApiException::invalidToken();
        }

        if (($claims['iss'] ?? null) !== $this->issuer || ! in_array($claims['typ'] ?? null, ['staff', 'customer'], true)) {
            throw ApiException::invalidToken();
        }

        return $claims;
    }
}
