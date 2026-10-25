<?php

namespace Tests\Feature;

use App\Repositories\CategoryRepository;
use App\Repositories\TableRepository;
use App\Services\AuthService;
use App\Services\MenuService;
use App\Support\Firestore\FirestoreClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Feature test terhadap Firestore Emulator (project demo-honeycake-test).
 * Data dikosongkan sebelum setiap test.
 */
abstract class FeatureTestCase extends TestCase
{
    protected const PASSWORD = 'Passw0rd!2026';

    protected FirestoreClient $db;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = $this->app->make(FirestoreClient::class);

        try {
            $this->db->resetEmulator();
        } catch (ConnectionException) {
            $this->fail('Firestore Emulator tidak berjalan. Jalankan: npm run emulator (di root monorepo).');
        }

        RateLimiter::clear('login');
    }

    /** @return array{token: string, user: array} */
    protected function staff(string $role = 'admin', ?string $email = null): array
    {
        $email ??= $role.'.'.uniqid().'@honeycake.test';
        $user = $this->app->make(AuthService::class)->createActive(ucfirst($role).' Test', $email, self::PASSWORD, $role);

        $token = $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD])
            ->assertOk()
            ->json('data.accessToken');

        return ['token' => $token, 'user' => $user];
    }

    protected function as(string $token): static
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    protected function category(string $name = 'Dessert'): array
    {
        return $this->app->make(CategoryRepository::class)->create(['name' => $name, 'sortOrder' => 1, 'isDeleted' => false]);
    }

    protected function menu(array $overrides = []): array
    {
        return $this->app->make(MenuService::class)->create(array_merge([
            'name' => 'Honey Spiced Cake',
            'categoryId' => $overrides['categoryId'] ?? $this->category()['id'],
            'price' => 35000,
            'description' => 'Kue madu',
            'variants' => [['name' => 'Ukuran', 'options' => [
                ['label' => 'Regular', 'extraPrice' => 0],
                ['label' => 'Large', 'extraPrice' => 10000],
            ]]],
        ], $overrides));
    }

    protected function table(int $number = 5): array
    {
        return $this->app->make(TableRepository::class)->create([
            'tableNumber' => $number,
            'capacity' => 4,
            'isActive' => true,
            'isDeleted' => false,
            'currentSessionId' => null,
            'createdAt' => now(),
        ]);
    }

    /** Membuat sesi lewat API dan menukar QR menjadi JWT customer. */
    protected function openSession(?array $table = null, ?string $staffToken = null): array
    {
        $table ??= $this->table();
        $staffToken ??= $this->staff('waiter')['token'];

        $created = $this->as($staffToken)->postJson("/api/v1/tables/{$table['id']}/sessions")->assertCreated();
        $qrToken = $created->json('data.token');

        $entered = $this->flushHeaders()->postJson('/api/v1/sessions/enter', ['token' => $qrToken])->assertOk();

        return [
            'sessionId' => $created->json('data.session.id'),
            'qrToken' => $qrToken,
            'customerToken' => $entered->json('data.accessToken'),
            'table' => $table,
        ];
    }

    protected function assertError(TestResponse $response, int $status, string $code): void
    {
        $response->assertStatus($status)->assertJsonPath('success', false)->assertJsonPath('error.code', $code);
    }
}
