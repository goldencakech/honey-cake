<?php

namespace Tests\Feature;

use App\Repositories\CategoryRepository;
use App\Repositories\TableRepository;
use App\Services\AuthService;
use App\Services\MenuService;
use App\Support\Firestore\FirestoreClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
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

    /**
     * Midtrans palsu yang mengikuti perilaku asli: status 404 sampai pelanggan memilih metode
     * ($state->status diisi), token Snap bisa dibatalkan, transaksi pending bisa dibatalkan.
     *
     * @return object{status: ?string, amount: int, created: int, cancelled: list<string>, cancelFails: bool}
     */
    protected function fakeMidtrans(): object
    {
        config()->set('services.midtrans.server_key', 'sandbox-server-key');
        config()->set('services.midtrans.is_production', false);
        $state = (object) ['status' => null, 'amount' => 0, 'created' => 0, 'cancelled' => [], 'cancelFails' => false];
        Http::fake(['*midtrans.com/*' => function (Request $request) use ($state) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/snap/v1/transactions') {
                $state->created++;
                $state->amount = $request['transaction_details']['gross_amount'];

                return Http::response([
                    'token' => "snap-{$state->created}",
                    'redirect_url' => "https://app.sandbox.midtrans.com/snap/v4/redirection/snap-{$state->created}",
                ], 201);
            }
            if (str_ends_with($path, '/cancel')) {
                // Core API asli membalas 500 bila isi permintaannya "[]".
                if (str_starts_with($path, '/v2/') && $request->body() !== '') {
                    return Http::response(['status_code' => '500', 'status_message' => 'Sorry. Our system is recovering from unexpected issues. Please retry.'], 500);
                }
                if ($state->cancelFails) {
                    return Http::response(['status_code' => '412', 'error_messages' => ['Transaction is on progress']], 412);
                }
                $state->cancelled[] = $path;

                return Http::response(['status_code' => '200', 'transaction_status' => 'cancel']);
            }
            if ($state->status === null) {
                return Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404);
            }

            return Http::response([
                'order_id' => basename(dirname($path)),
                'status_code' => '200',
                'gross_amount' => $state->amount.'.00',
                'transaction_status' => $state->status,
                'transaction_id' => 'midtrans-transaction-123',
                'fraud_status' => 'accept',
            ]);
        }]);

        return $state;
    }

    protected function assertError(TestResponse $response, int $status, string $code): void
    {
        $response->assertStatus($status)->assertJsonPath('success', false)->assertJsonPath('error.code', $code);
    }
}
