<?php

namespace Tests\Feature;

use App\Repositories\UserRepository;
use Firebase\JWT\JWT;

class AuthTest extends FeatureTestCase
{
    private function registerPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ayu Waiter',
            'email' => 'ayu@honeycake.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $overrides);
    }

    /** TC-AUTH-01 */
    public function test_register_creates_inactive_account_with_bcrypt_hash(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registerPayload())
            ->assertCreated()
            ->assertJsonPath('data.isActive', false);

        $user = $this->app->make(UserRepository::class)->find($response->json('data.id'));
        $this->assertFalse($user['isActive']);
        $this->assertNull($user['role']);
        $this->assertStringStartsWith('$2y$', $user['passwordHash']);
        $this->assertArrayNotHasKey('passwordHash', $response->json('data'));
    }

    /** TC-AUTH-02 */
    public function test_register_with_existing_email_returns_409(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registerPayload())->assertCreated();

        $this->assertError(
            $this->postJson('/api/v1/auth/register', $this->registerPayload(['email' => 'AYU@honeycake.com'])),
            409,
            'EMAIL_TAKEN',
        );
    }

    public function test_register_rejects_role_escalation_field(): void
    {
        $this->assertError(
            $this->postJson('/api/v1/auth/register', $this->registerPayload(['role' => 'admin'])),
            422,
            'VALIDATION_ERROR',
        );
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
        $this->postJson('/api/v1/auth/register', $this->registerPayload())->assertCreated();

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
