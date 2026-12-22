<?php

namespace Tests\Feature;

use App\Repositories\UserRepository;
use App\Services\AuthService;
use Firebase\JWT\JWT;

class AuthTest extends FeatureTestCase
{
    private function accountPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ayu Waiter',
            'email' => 'ayu@honeycake.com',
            'password' => self::PASSWORD,
            'role' => 'waiter',
        ], $overrides);
    }

    /** TC-AUTH-01: akun hanya bisa dibuat Admin; pendaftaran mandiri tidak ada. */
    public function test_only_admin_can_create_accounts(): void
    {
        $this->postJson('/api/v1/auth/register', $this->accountPayload())->assertNotFound();
        $this->assertError($this->postJson('/api/v1/users', $this->accountPayload()), 401, 'UNAUTHORIZED');
        $this->assertError($this->as($this->staff('cashier')['token'])->postJson('/api/v1/users', $this->accountPayload()), 403, 'FORBIDDEN');

        $response = $this->as($this->staff('admin')['token'])->postJson('/api/v1/users', $this->accountPayload())
            ->assertCreated()
            ->assertJsonPath('data.isActive', true)
            ->assertJsonPath('data.role', 'waiter');

        $user = $this->app->make(UserRepository::class)->find($response->json('data.id'));
        $this->assertStringStartsWith('$2y$', $user['passwordHash']);
        $this->assertArrayNotHasKey('passwordHash', $response->json('data'));
    }

    /** TC-AUTH-02 */
    public function test_create_account_with_existing_email_returns_409(): void
    {
        $admin = $this->staff('admin')['token'];
        $this->as($admin)->postJson('/api/v1/users', $this->accountPayload())->assertCreated();

        $this->assertError(
            $this->as($admin)->postJson('/api/v1/users', $this->accountPayload(['email' => 'AYU@honeycake.com'])),
            409,
            'EMAIL_TAKEN',
        );
    }

    public function test_admin_resets_password_and_revokes_old_tokens(): void
    {
        $admin = $this->staff('admin')['token'];
        $waiter = $this->staff('waiter', 'ayu@honeycake.com');
        $url = "/api/v1/users/{$waiter['user']['id']}/reset-password";
        $login = fn (string $password) => $this->flushHeaders()->postJson('/api/v1/auth/login', ['email' => 'ayu@honeycake.com', 'password' => $password]);

        $this->assertError($this->as($waiter['token'])->postJson($url, ['password' => 'Baru12345']), 403, 'FORBIDDEN');
        $this->assertError($this->as($admin)->postJson($url, ['password' => 'pendek1']), 422, 'VALIDATION_ERROR');
        $this->assertError($this->as($admin)->postJson('/api/v1/users/tidak-ada/reset-password', ['password' => 'Baru12345']), 404, 'NOT_FOUND');
        $this->as($waiter['token'])->getJson('/api/v1/auth/me')->assertOk();

        $response = $this->as($admin)->postJson($url, ['password' => 'Baru12345'])->assertOk();
        $this->assertArrayNotHasKey('passwordHash', $response->json('data'));

        $this->assertError($this->as($waiter['token'])->getJson('/api/v1/auth/me'), 401, 'INVALID_TOKEN');
        $this->assertError($login(self::PASSWORD), 401, 'UNAUTHORIZED');
        $login('Baru12345')->assertOk()->assertJsonPath('data.user.role', 'waiter');
    }

    public function test_admin_updates_name_and_email(): void
    {
        $admin = $this->staff('admin')['token'];
        $waiter = $this->staff('waiter', 'ayu@honeycake.com');
        $this->staff('kitchen', 'dapur@honeycake.com');
        $url = "/api/v1/users/{$waiter['user']['id']}";
        $login = fn (string $email) => $this->flushHeaders()->postJson('/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD]);

        $this->assertError($this->as($waiter['token'])->patchJson($url, ['email' => 'baru@honeycake.com']), 403, 'FORBIDDEN');
        $this->assertError($this->as($admin)->patchJson($url, ['email' => 'bukan-email']), 422, 'VALIDATION_ERROR');
        $this->assertError($this->as($admin)->patchJson($url, ['name' => 'Gagal', 'email' => 'DAPUR@honeycake.com']), 409, 'EMAIL_TAKEN');
        $login('ayu@honeycake.com')->assertOk()->assertJsonPath('data.user.name', $waiter['user']['name']);

        $this->as($admin)->patchJson($url, ['name' => 'Ayu Lestari', 'email' => 'Ayu.Baru@honeycake.com'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Ayu Lestari')
            ->assertJsonPath('data.email', 'ayu.baru@honeycake.com')
            ->assertJsonPath('data.role', 'waiter');

        // Token lama tetap berlaku, login hanya bisa dengan email baru.
        $this->as($waiter['token'])->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', 'ayu.baru@honeycake.com');
        $this->assertError($login('ayu@honeycake.com'), 401, 'UNAUTHORIZED');
        $login('ayu.baru@honeycake.com')->assertOk();

        // Email yang sama boleh dikirim ulang; email lama bisa dipakai akun lain.
        $this->as($admin)->patchJson($url, ['email' => 'ayu.baru@honeycake.com'])->assertOk();
        $this->as($admin)->postJson('/api/v1/users', $this->accountPayload())->assertCreated();
    }

    /** TC-AUTH-03 */
    public function test_login_active_account_returns_jwt_with_role_and_exp(): void
    {
        $this->staff('cashier', 'kasir@honeycake.com');

        $response = $this->postJson('/api/v1/auth/login', ['email' => 'kasir@honeycake.com', 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.tokenType', 'Bearer')
            ->assertJsonPath('data.expiresIn', 28800)
            ->assertJsonPath('data.user.role', 'cashier');

        $payload = json_decode(base64_decode(strtr(explode('.', $response->json('data.accessToken'))[1], '-_', '+/')), true);
        $this->assertSame('cashier', $payload['role']);
        $this->assertSame(28800, $payload['exp'] - $payload['iat']);

        $this->as($response->json('data.accessToken'))->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.email', 'kasir@honeycake.com');
    }

    /** TC-AUTH-04 */
    public function test_login_inactive_or_wrong_password(): void
    {
        $user = $this->staff('waiter', 'ayu@honeycake.com')['user'];
        $this->app->make(AuthService::class)->updateUser($user['id'], ['isActive' => false]);

        $this->assertError(
            $this->postJson('/api/v1/auth/login', ['email' => 'ayu@honeycake.com', 'password' => self::PASSWORD]),
            403,
            'ACCOUNT_INACTIVE',
        );
        $this->assertError(
            $this->postJson('/api/v1/auth/login', ['email' => 'ayu@honeycake.com', 'password' => 'salah123']),
            401,
            'UNAUTHORIZED',
        );
    }

    public function test_logout_revokes_existing_token(): void
    {
        $token = $this->staff('waiter')['token'];

        $this->as($token)->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertError($this->as($token)->getJson('/api/v1/auth/me'), 401, 'INVALID_TOKEN');
    }

    public function test_deactivated_account_token_is_rejected(): void
    {
        $admin = $this->staff('admin');
        $waiter = $this->staff('waiter');

        $this->as($admin['token'])->patchJson("/api/v1/users/{$waiter['user']['id']}", ['isActive' => false])->assertOk();

        $this->assertError($this->as($waiter['token'])->getJson('/api/v1/auth/me'), 401, 'INVALID_TOKEN');
    }

    public function test_tampered_none_and_expired_tokens_are_rejected(): void
    {
        $staff = $this->staff('waiter');
        [$header, $payload, $signature] = explode('.', $staff['token']);

        // Payload diubah (role -> admin) tanpa tanda tangan ulang.
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
        $claims['role'] = 'admin';
        $forged = $header.'.'.rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=').'.'.$signature;
        $this->assertError($this->as($forged)->getJson('/api/v1/auth/me'), 401, 'INVALID_TOKEN');

        // alg: none
        $none = rtrim(strtr(base64_encode('{"alg":"none","typ":"JWT"}'), '+/', '-_'), '=').'.'.$payload.'.';
        $this->assertError($this->as($none)->getJson('/api/v1/auth/me'), 401, 'INVALID_TOKEN');

        // Kedaluwarsa
        $expired = JWT::encode(array_merge($claims, ['role' => 'waiter', 'exp' => time() - 10]), config('honeycake.jwt.secret'), 'HS256');
        $this->assertError($this->as($expired)->getJson('/api/v1/auth/me'), 401, 'INVALID_TOKEN');

        // Tanpa token
        $this->assertError($this->flushHeaders()->getJson('/api/v1/auth/me'), 401, 'UNAUTHORIZED');
    }

    public function test_login_is_rate_limited(): void
    {
        foreach (range(1, 5) as $_) {
            $this->postJson('/api/v1/auth/login', ['email' => 'x@honeycake.com', 'password' => 'salah123'])->assertStatus(401);
        }

        $this->assertError(
            $this->postJson('/api/v1/auth/login', ['email' => 'x@honeycake.com', 'password' => 'salah123']),
            429,
            'RATE_LIMITED',
        );
    }
}
