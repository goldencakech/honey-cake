<?php

namespace Tests\Unit;

use App\Exceptions\ApiException;
use App\Services\JwtService;
use Firebase\JWT\JWT;
use PHPUnit\Framework\TestCase;

class JwtServiceTest extends TestCase
{
    private const SECRET = 'unit-test-secret-0123456789abcdef0123456789';

    private function service(): JwtService
    {
        return new JwtService(self::SECRET, 'honeycake-api', 28800);
    }

    public function test_issues_and_decodes_staff_token(): void
    {
        $token = $this->service()->issueStaffToken(['id' => 'u1', 'role' => 'cashier', 'tokenVersion' => 3]);
        $claims = $this->service()->decode($token);

        $this->assertSame('u1', $claims['sub']);
        $this->assertSame('cashier', $claims['role']);
        $this->assertSame(3, $claims['tv']);
        $this->assertSame('staff', $claims['typ']);
    }

    public function test_rejects_other_algorithm_and_wrong_secret(): void
    {
        $claims = ['iss' => 'honeycake-api', 'typ' => 'staff', 'sub' => 'u1', 'exp' => time() + 60];

        foreach ([
            JWT::encode($claims, str_repeat(self::SECRET, 2), 'HS512'),
            JWT::encode($claims, 'another-secret-0123456789abcdef0123456789', 'HS256'),
        ] as $token) {
            try {
                $this->service()->decode($token);
                $this->fail('Token seharusnya ditolak');
            } catch (ApiException $e) {
                $this->assertSame('INVALID_TOKEN', $e->errorCode);
            }
        }
    }

    public function test_rejects_short_secret(): void
    {
        $this->expectException(\RuntimeException::class);
        new JwtService('short', 'honeycake-api', 60);
    }
}
