<?php

namespace Tests\Feature;

use App\Repositories\DailyStatsRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\SessionRepository;
use App\Repositories\TableRepository;
use Illuminate\Support\Facades\Http;

class PaymentTest extends FeatureTestCase
{
    /** TC-PAY-01 */
    public function test_cashier_close_records_payment_stats_and_frees_table(): void
    {
        $cake = $this->menu();
        $session = $this->openSession();
        $cashier = $this->staff('cashier');
        $waiter = $this->staff('waiter')['token'];
        $items = ['items' => [['menuId' => $cake['id'], 'quantity' => 2, 'variants' => [['name' => 'Ukuran', 'label' => 'Large']]]]];

        $this->as($session['customerToken'])->postJson('/api/v1/orders', $items)->assertCreated();
        $cancelId = $this->as($session['customerToken'])->postJson('/api/v1/orders', $items)->json('data.orderId');
        $this->as($waiter)->patchJson("/api/v1/orders/{$cancelId}/cancel")->assertOk();

        // Tidak bisa ditutup sebelum Request Bill
        $this->assertError($this->as($cashier['token'])->postJson("/api/v1/sessions/{$session['sessionId']}/close"), 409, 'INVALID_TRANSITION');

        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'CASH'])
            ->assertOk()->assertJsonPath('data.paymentInfo.title', 'Bayar di Kasir');

        $this->as($cashier['token'])->getJson('/api/v1/sessions?status=BILL_REQUESTED&withOrders=1')
            ->assertOk()->assertJsonPath('data.0.total', 90000)->assertJsonPath('data.0.undeliveredCount', 1);

        $this->as($cashier['token'])->postJson("/api/v1/sessions/{$session['sessionId']}/close")
            ->assertOk()
            ->assertJsonPath('data.session.status', 'CLOSED')
            ->assertJsonPath('data.payment.totalAmount', 90000)
            ->assertJsonPath('data.payment.method', 'CASH');

        $payments = $this->app->make(PaymentRepository::class)->paidBetween(today(), today()->addDay());
        $this->assertCount(1, $payments);
        $this->assertSame($cashier['user']['id'], $payments[0]['confirmedBy']);

        $stats = $this->app->make(DailyStatsRepository::class)->find(now()->format('Y-m-d'));
        $this->assertSame(90000, $stats['totalSales']);
        $this->assertSame(1, $stats['paidSessions']);
        $this->assertSame(2, $stats['itemCounts'][$cake['id']]);

        $this->assertNull($this->app->make(TableRepository::class)->find($session['table']['id'])['currentSessionId']);

        // Token lama tidak berlaku lagi
        $this->assertError($this->as($session['customerToken'])->getJson('/api/v1/orders/mine'), 410, 'SESSION_EXPIRED');
        $this->assertError($this->flushHeaders()->postJson('/api/v1/sessions/enter', ['token' => $session['qrToken']]), 410, 'SESSION_EXPIRED');

        // Dashboard membaca agregat
        $this->as($cashier['token'])->getJson('/api/v1/dashboard/summary')
            ->assertOk()->assertJsonPath('data.salesToday', 90000)->assertJsonPath('data.activeTables', 0);
        $this->as($cashier['token'])->getJson('/api/v1/dashboard/top-menus')
            ->assertOk()->assertJsonPath('data.0.name', 'Honey Spiced Cake')->assertJsonPath('data.0.quantity', 2);
        $this->as($cashier['token'])->getJson('/api/v1/dashboard/sales?days=7')
            ->assertOk()->assertJsonCount(7, 'data')->assertJsonPath('data.6.totalSales', 90000);
    }

    public function test_midtrans_notification_settles_once_and_closes_session(): void
    {
        $serverKey = 'sandbox-server-key';
        config()->set('services.midtrans.server_key', $serverKey);
        config()->set('services.midtrans.is_production', false);
        Http::fake(['*snap/v1/transactions' => Http::response([
            'token' => 'snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test-token',
        ], 201)]);

        $cake = $this->menu();
        $session = $this->openSession();
        $this->as($session['customerToken'])->postJson('/api/v1/orders', [
            'items' => [['menuId' => $cake['id'], 'quantity' => 1]],
        ])->assertCreated();
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'E_WALLET'])->assertOk();

        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/payment', [])->assertOk()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.redirectUrl', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test-token');

        $cashier = $this->staff('cashier');
        $this->as($cashier['token'])->postJson("/api/v1/sessions/{$session['sessionId']}/close")
            ->assertStatus(409)->assertJsonPath('error.code', 'ONLINE_PAYMENT_REQUIRED');
        $this->as($cashier['token'])->postJson("/api/v1/sessions/{$session['sessionId']}/reopen")
            ->assertStatus(409)->assertJsonPath('error.code', 'PAYMENT_PENDING');
        $admin = $this->staff('admin');
        $this->as($admin['token'])->postJson("/api/v1/sessions/{$session['sessionId']}/force-close")
            ->assertOk()->assertJsonPath('data.status', 'CLOSED');

        $repository = $this->app->make(PaymentRepository::class);
        $payment = $repository->get($repository->query()->where('sessionId', '==', $session['sessionId']))[0];
        $this->assertSame('PENDING', $payment['status']);
        $this->assertSame(35000, $payment['totalAmount']);
        $this->assertSame('CLOSED', $this->app->make(SessionRepository::class)->find($session['sessionId'])['status']);
        $this->assertError(
            $this->as($session['customerToken'])->getJson('/api/v1/sessions/current'),
            410,
            'SESSION_FORCE_CLOSED',
        );

        $pending = $this->notification($payment['providerOrderId'], '35000.00', $serverKey, 'pending');
        $this->postJson('/api/v1/payments/midtrans/notification', $pending)->assertOk();
        $this->assertSame('CLOSED', $this->app->make(SessionRepository::class)->find($session['sessionId'])['status']);

        $settled = $this->notification($payment['providerOrderId'], '35000.00', $serverKey, 'settlement');
        $this->postJson('/api/v1/payments/midtrans/notification', $settled)->assertOk();
        $this->postJson('/api/v1/payments/midtrans/notification', $settled)->assertOk();

        $payment = $this->app->make(PaymentRepository::class)->find($payment['id']);
        $this->assertSame('PAID', $payment['status']);
        $this->assertSame('CLOSED', $this->app->make(SessionRepository::class)->find($session['sessionId'])['status']);
        $this->assertError(
            $this->as($session['customerToken'])->getJson('/api/v1/sessions/current'),
            410,
            'SESSION_EXPIRED',
        );
        $this->assertNull($this->app->make(TableRepository::class)->find($session['table']['id'])['currentSessionId']);

        $stats = $this->app->make(DailyStatsRepository::class)->find(now()->format('Y-m-d'));
        $this->assertSame(35000, $stats['totalSales']);
        $this->assertSame(1, $stats['paidSessions']);
    }

    public function test_cashier_can_create_and_recover_midtrans_link(): void
    {
        config()->set('services.midtrans.server_key', 'sandbox-server-key');
        Http::fake(['*snap/v1/transactions' => Http::response([
            'token' => 'snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/recover-token',
        ], 201)]);

        $cake = $this->menu();
        $session = $this->openSession();
        $cashier = $this->staff('cashier')['token'];
        $waiter = $this->staff('waiter')['token'];
        $this->as($session['customerToken'])->postJson('/api/v1/orders', [
            'items' => [['menuId' => $cake['id'], 'quantity' => 1]],
        ])->assertCreated();
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'E_WALLET'])->assertOk();

        // Pelanggan belum membuka checkout: kasir belum melihat link
        $this->as($cashier)->getJson('/api/v1/sessions?status=BILL_REQUESTED&withOrders=1')
            ->assertOk()->assertJsonPath('data.0.onlinePayment', null);

        // Hanya kasir/admin yang boleh membuat link untuk sesi
        $this->assertError($this->as($waiter)->postJson("/api/v1/sessions/{$session['sessionId']}/payment"), 403, 'FORBIDDEN');

        $this->as($cashier)->postJson("/api/v1/sessions/{$session['sessionId']}/payment")
            ->assertOk()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.redirectUrl', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/recover-token');

        $this->as($cashier)->getJson('/api/v1/sessions?status=BILL_REQUESTED&withOrders=1')
            ->assertOk()
            ->assertJsonPath('data.0.onlinePayment.status', 'PENDING')
            ->assertJsonPath('data.0.onlinePayment.totalAmount', 35000)
            ->assertJsonPath('data.0.onlinePayment.redirectUrl', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/recover-token');

        // Pelanggan yang menekan bayar lagi memakai transaksi yang sama, bukan membuat baru
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/payment', [])->assertOk()
            ->assertJsonPath('data.redirectUrl', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/recover-token');
        $this->assertCount(1, Http::recorded(fn ($request) => str_contains($request->url(), 'snap/v1/transactions')));

        $repository = $this->app->make(PaymentRepository::class);
        $this->assertCount(1, $repository->get($repository->query()->where('sessionId', '==', $session['sessionId'])));
    }

    public function test_invalid_midtrans_signature_does_not_settle_payment(): void
    {
        config()->set('services.midtrans.server_key', 'sandbox-server-key');
        Http::fake(['*snap/v1/transactions' => Http::response([
            'token' => 'snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test-token',
        ], 201)]);

        $cake = $this->menu();
        $session = $this->openSession();
        $this->as($session['customerToken'])->postJson('/api/v1/orders', [
            'items' => [['menuId' => $cake['id'], 'quantity' => 1]],
        ])->assertCreated();
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'M_BANKING'])->assertOk();
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/payment', [])->assertOk();

        $repository = $this->app->make(PaymentRepository::class);
        $payment = $repository->get($repository->query()->where('sessionId', '==', $session['sessionId']))[0];
        $notification = $this->notification($payment['providerOrderId'], '35000.00', 'sandbox-server-key', 'settlement');
        $notification['signature_key'] = str_repeat('0', 128);

        $this->postJson('/api/v1/payments/midtrans/notification', $notification)
            ->assertUnauthorized()->assertJsonPath('error.code', 'INVALID_PAYMENT_SIGNATURE');
        $this->assertSame('PENDING', $repository->find($payment['id'])['status']);
        $this->assertSame('BILL_REQUESTED', $this->app->make(SessionRepository::class)->find($session['sessionId'])['status']);
    }

    public function test_customer_return_refreshes_settlement_from_midtrans_status_api(): void
    {
        $serverKey = 'sandbox-server-key';
        config()->set('services.midtrans.server_key', $serverKey);
        config()->set('services.midtrans.is_production', false);
        Http::fake([
            '*snap/v1/transactions' => Http::response([
                'token' => 'snap-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test-token',
            ], 201),
            '*v2/*/status' => function (\Illuminate\Http\Client\Request $request) {
                $orderId = basename(dirname((string) parse_url($request->url(), PHP_URL_PATH)));

                return Http::response([
                    'order_id' => $orderId,
                    'status_code' => '200',
                    'gross_amount' => '35000.00',
                    'transaction_status' => 'settlement',
                    'transaction_id' => 'midtrans-transaction-123',
                    'fraud_status' => 'accept',
                ]);
            },
        ]);

        $cake = $this->menu();
        $session = $this->openSession();
        $this->as($session['customerToken'])->postJson('/api/v1/orders', [
            'items' => [['menuId' => $cake['id'], 'quantity' => 1]],
        ])->assertCreated();
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'E_WALLET'])->assertOk();
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/payment', [])->assertOk();

        $repository = $this->app->make(PaymentRepository::class);
        $payment = $repository->get($repository->query()->where('sessionId', '==', $session['sessionId']))[0];

        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/payment/refresh')
            ->assertOk()->assertJsonPath('data.status', 'PAID');

        $this->assertSame('PAID', $repository->find($payment['id'])['status']);
        $this->assertSame('CLOSED', $this->app->make(SessionRepository::class)->find($session['sessionId'])['status']);
    }

    private function notification(string $orderId, string $amount, string $serverKey, string $status): array
    {
        $notification = [
            'order_id' => $orderId,
            'status_code' => '200',
            'gross_amount' => $amount,
            'transaction_status' => $status,
            'transaction_id' => 'midtrans-transaction-123',
            'fraud_status' => 'accept',
        ];
        $notification['signature_key'] = hash('sha512', $orderId.'200'.$amount.$serverKey);

        return $notification;
    }
}
