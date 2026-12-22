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

        $this->assertError($this->as($cashier['token'])->postJson("/api/v1/sessions/{$session['sessionId']}/close"), 409, 'SHIFT_REQUIRED');
        $shiftId = $this->as($cashier['token'])->postJson('/api/v1/shifts', ['period' => 'MORNING', 'openingCash' => 100000])
            ->assertCreated()->json('data.id');

        $this->as($cashier['token'])->postJson("/api/v1/sessions/{$session['sessionId']}/close")
            ->assertOk()
            ->assertJsonPath('data.session.status', 'CLOSED')
            ->assertJsonPath('data.payment.totalAmount', 90000)
            ->assertJsonPath('data.payment.method', 'CASH')
            ->assertJsonPath('data.payment.channel', 'DINE_IN')
            ->assertJsonPath('data.payment.shiftId', $shiftId);
        $this->as($cashier['token'])->getJson('/api/v1/shifts/current')->assertOk()
            ->assertJsonPath('data.sales.CASH', 90000)->assertJsonPath('data.expectedCash', 190000);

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
        // Dicatat lewat jalur settle() bersama: berlabel channel, tanpa shift (tidak ada shift terbuka).
        $this->assertSame('DINE_IN', $payment['channel']);
        $this->assertSame('E_WALLET', $payment['method']);
        $this->assertSame('MIDTRANS', $payment['confirmedBy']);
        $this->assertNull($payment['shiftId']);
        $this->assertSame('midtrans-transaction-123', $payment['providerTransactionId']);
        $this->assertSame('CLOSED', $this->app->make(SessionRepository::class)->find($session['sessionId'])['status']);
        $this->assertSame($payment['id'], $this->app->make(SessionRepository::class)->find($session['sessionId'])['paymentId']);
        $this->assertError(
            $this->as($session['customerToken'])->getJson('/api/v1/sessions/current'),
            410,
            'SESSION_EXPIRED',
        );
        $this->assertNull($this->app->make(TableRepository::class)->find($session['table']['id'])['currentSessionId']);

        $stats = $this->app->make(DailyStatsRepository::class)->find(now()->format('Y-m-d'));
        $this->assertSame(35000, $stats['totalSales']);
        $this->assertSame(1, $stats['paidSessions']);
        $this->assertSame(1, $stats['itemCounts'][$cake['id']]);

        // Pesanan yang sudah lunas via Midtrans tidak bisa dibatalkan walau sesi ditutup paksa.
        $orderId = $this->as($cashier['token'])->getJson("/api/v1/sessions/{$session['sessionId']}")->json('data.orders.0.id');
        $this->assertError($this->as($cashier['token'])->patchJson("/api/v1/orders/{$orderId}/cancel"), 409, 'ORDER_ALREADY_PAID');
    }

    public function test_midtrans_settlement_joins_open_shift_as_non_cash_and_reports_only_paid(): void
    {
        $serverKey = 'sandbox-server-key';
        config()->set('services.midtrans.server_key', $serverKey);
        config()->set('services.midtrans.is_production', false);
        Http::fake(['*snap/v1/transactions' => Http::response([
            'token' => 'snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test-token',
        ], 201)]);

        $cake = $this->menu();
        $cashier = $this->staff('cashier')['token'];
        $waiter = $this->staff('waiter')['token'];
        $admin = $this->staff('admin')['token'];
        $shiftId = $this->as($cashier)->postJson('/api/v1/shifts', ['period' => 'MORNING', 'openingCash' => 50000])
            ->assertCreated()->json('data.id');

        $session = $this->openSession();
        $orderId = $this->as($session['customerToken'])->postJson('/api/v1/orders', [
            'items' => [['menuId' => $cake['id'], 'quantity' => 1]],
        ])->assertCreated()->json('data.orderId');
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'M_BANKING'])->assertOk();

        // Percobaan pertama kedaluwarsa: FAILED, tidak masuk laporan.
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/payment', [])->assertOk();
        $repository = $this->app->make(PaymentRepository::class);
        $first = $repository->get($repository->query()->where('sessionId', '==', $session['sessionId']))[0];
        // Saat Midtrans menunggu, pesanan tidak boleh dibatalkan (jumlah tagihan akan berubah).
        $this->assertError($this->as($waiter)->patchJson("/api/v1/orders/{$orderId}/cancel"), 409, 'PAYMENT_PENDING');
        $this->postJson('/api/v1/payments/midtrans/notification', $this->notification($first['providerOrderId'], '35000.00', $serverKey, 'expire'))->assertOk();
        $this->assertSame('FAILED', $repository->find($first['id'])['status']);

        // Kasir tetap tidak bisa menutup manual sesi M_BANKING pelanggan.
        $this->assertError($this->as($cashier)->postJson("/api/v1/sessions/{$session['sessionId']}/close", ['shiftId' => $shiftId]), 409, 'ONLINE_PAYMENT_REQUIRED');

        // Percobaan kedua lunas.
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/payment', [])->assertOk()->assertJsonPath('data.status', 'PENDING');
        $second = array_values(array_filter(
            $repository->get($repository->query()->where('sessionId', '==', $session['sessionId'])),
            fn ($p) => $p['id'] !== $first['id'],
        ))[0];
        $this->postJson('/api/v1/payments/midtrans/notification', $this->notification($second['providerOrderId'], '35000.00', $serverKey, 'settlement'))->assertOk();

        $paid = $repository->find($second['id']);
        $this->assertSame('PAID', $paid['status']);
        $this->assertSame($shiftId, $paid['shiftId']);

        // Shift: tercatat sebagai non-tunai, kas laci yang diharapkan tidak berubah.
        $this->as($cashier)->getJson('/api/v1/shifts/current')->assertOk()
            ->assertJsonPath('data.sales.M_BANKING', 35000)->assertJsonPath('data.sales.CASH', 0)
            ->assertJsonPath('data.paymentCount', 1)->assertJsonPath('data.expectedCash', 50000);
        $this->as($cashier)->getJson("/api/v1/shifts/{$shiftId}")->assertOk()->assertJsonCount(1, 'data.payments');

        // Laporan hanya menghitung payment PAID (attempt FAILED diabaikan).
        $this->as($admin)->getJson('/api/v1/reports/daily?date='.now()->format('Y-m-d'))->assertOk()
            ->assertJsonPath('data.totalSales', 35000)->assertJsonPath('data.paidSessions', 1)
            ->assertJsonPath('data.byChannel.DINE_IN.count', 1)->assertJsonPath('data.byChannel.DINE_IN.total', 35000)
            ->assertJsonPath('data.byMethod.M_BANKING.total', 35000)
            ->assertJsonPath('data.items.0.quantity', 1)
            ->assertJsonCount(1, 'data.payments');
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

    public function test_unsigned_notification_only_applies_status_confirmed_by_midtrans(): void
    {
        config()->set('services.midtrans.server_key', 'sandbox-server-key');
        $midtrans = ['http' => 200, 'status' => 'pending', 'amount' => '35000.00'];
        Http::fake([
            '*snap/v1/transactions' => Http::response([
                'token' => 'snap-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test-token',
            ], 201),
            '*v2/*/status' => function (\Illuminate\Http\Client\Request $request) use (&$midtrans) {
                return Http::response([
                    'order_id' => basename(dirname((string) parse_url($request->url(), PHP_URL_PATH))),
                    'status_code' => '200',
                    'gross_amount' => $midtrans['amount'],
                    'transaction_status' => $midtrans['status'],
                    'transaction_id' => 'midtrans-transaction-123',
                    'fraud_status' => 'accept',
                ], $midtrans['http']);
            },
        ]);

        $cake = $this->menu();
        $session = $this->openSession();
        $this->as($session['customerToken'])->postJson('/api/v1/orders', [
            'items' => [['menuId' => $cake['id'], 'quantity' => 1]],
        ])->assertCreated();
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'M_BANKING'])->assertOk();
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/payment', [])->assertOk();

        $repository = $this->app->make(PaymentRepository::class);
        $payment = $repository->get($repository->query()->where('sessionId', '==', $session['sessionId']))[0];
        $url = '/api/v1/payments/midtrans/notification';
        $forged = $this->notification($payment['providerOrderId'], '35000.00', 'kunci-lain', 'settlement');
        $sessionStatus = fn () => $this->app->make(SessionRepository::class)->find($session['sessionId'])['status'];

        // Order tidak dikenal atau isi kosong: ditolak tanpa bertanya ke Midtrans.
        $this->postJson($url, array_merge($forged, ['order_id' => 'HC-palsu']))
            ->assertUnauthorized()->assertJsonPath('error.code', 'INVALID_PAYMENT_SIGNATURE');
        $this->postJson($url, [])->assertUnauthorized();
        Http::assertNotSent(fn (\Illuminate\Http\Client\Request $request) => str_contains($request->url(), 'midtrans.com/v2/'));

        // Mengaku lunas, tetapi Midtrans menjawab belum, gagal, atau jumlahnya berbeda.
        $this->postJson($url, $forged)->assertOk();
        $midtrans = ['http' => 403, 'status' => 'settlement', 'amount' => '35000.00'];
        $this->postJson($url, $forged)->assertStatus(502);
        $midtrans = ['http' => 200, 'status' => 'settlement', 'amount' => '1.00'];
        $this->postJson($url, $forged)->assertStatus(502);
        $this->assertSame('PENDING', $repository->find($payment['id'])['status']);
        $this->assertSame('BILL_REQUESTED', $sessionStatus());

        // Midtrans memastikan lunas; notifikasi ulang tidak mengubah apa pun.
        $midtrans = ['http' => 200, 'status' => 'settlement', 'amount' => '35000.00'];
        $this->postJson($url, $forged)->assertOk();
        $this->assertSame('PAID', $repository->find($payment['id'])['status']);
        $this->assertSame('CLOSED', $sessionStatus());
        $this->postJson($url, array_merge($forged, ['transaction_status' => 'cancel']))->assertOk();
        $this->assertSame('PAID', $repository->find($payment['id'])['status']);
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
