<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    private const USER_CACHE_TTL = 30;

    public function __construct(
        private readonly UserRepository $users,
        private readonly JwtService $jwt,
    ) {}

    /** Akun hanya dibuat oleh Admin dan langsung aktif. */
    public function createActive(string $name, string $email, string $password, string $role): array
    {
        $now = now();

        return $this->users->createWithEmail([
            'name' => $name,
            'email' => $email,
            'passwordHash' => Hash::make($password),
            'role' => $role,
            'isActive' => true,
            'tokenVersion' => 1,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
    }

    /** @return array{user: array, token: string} */
    public function login(string $email, string $password): array
    {
        $user = $this->users->findByEmail($email);

        // Password diperiksa lebih dulu agar status akun tidak bocor ke penebak.
        if (! $user || ! Hash::check($password, $user['passwordHash'])) {
            throw ApiException::unauthorized('Email atau password salah.');
        }

        if (! $user['isActive'] || ! $user['role']) {
            throw new ApiException(403, 'ACCOUNT_INACTIVE', 'Akun tidak aktif. Hubungi Admin.');
        }

        return ['user' => $user, 'token' => $this->jwt->issueStaffToken($user)];
    }

    /** Menaikkan tokenVersion sehingga semua token lama tidak sah. */
    public function revokeTokens(string $userId): void
    {
        $user = $this->users->findOrFail($userId);
        $this->users->update($userId, [
            'tokenVersion' => (int) ($user['tokenVersion'] ?? 1) + 1,
            'updatedAt' => now(),
        ]);
        $this->forgetCachedUser($userId);
    }

    /** Mengganti password oleh Admin; semua token lama ikut dicabut. */
    public function resetPassword(string $userId, string $password): array
    {
        $user = $this->users->findOrFail($userId, message: 'Akun tidak ditemukan.');
        $changes = [
            'passwordHash' => Hash::make($password),
            'tokenVersion' => (int) ($user['tokenVersion'] ?? 1) + 1,
            'updatedAt' => now(),
        ];
        $this->users->update($userId, $changes);
        $this->forgetCachedUser($userId);

        return array_merge($user, $changes);
    }

    /** Data user untuk verifikasi token, di-cache singkat agar hemat pembacaan Firestore. */
    public function cachedUser(string $userId): ?array
    {
        return Cache::remember("auth.user.{$userId}", self::USER_CACHE_TTL, fn () => $this->users->find($userId));
    }

    public function forgetCachedUser(string $userId): void
    {
        Cache::forget("auth.user.{$userId}");
    }

    public function updateUser(string $userId, array $changes): array
    {
        $user = $this->users->findOrFail($userId, message: 'Akun tidak ditemukan.');
        $changes = array_intersect_key($changes, array_flip(['name', 'email', 'role', 'isActive']));

        if (($changes['isActive'] ?? null) === true && empty($changes['role'] ?? $user['role'])) {
            throw ApiException::validation('Tetapkan role sebelum mengaktifkan akun.', ['role' => ['Role wajib diisi.']]);
        }

        // Menonaktifkan akun atau mengganti role mencabut token yang sedang berlaku.
        $deactivated = ($changes['isActive'] ?? true) === false && $user['isActive'];
        $roleChanged = isset($changes['role']) && $changes['role'] !== $user['role'];
        if ($deactivated || $roleChanged) {
            $changes['tokenVersion'] = (int) ($user['tokenVersion'] ?? 1) + 1;
        }

        $changes['updatedAt'] = now();
        if (isset($changes['email'])) {
            $changes = $this->users->updateWithEmail($userId, $changes);
        } else {
            $this->users->update($userId, $changes);
        }
        $this->forgetCachedUser($userId);

        return array_merge($user, $changes);
    }
}
