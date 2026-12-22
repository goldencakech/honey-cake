<?php

namespace Tests\Feature;

use App\Repositories\DailyStatsRepository;

class CashierOrderTest extends FeatureTestCase
{
    private const PATH = '/api/v1/cashier/orders';

    private function online(string $platform, string $externalOrderId, string $menuId, int $quantity = 1, array $extra = []): array
    {
        return array_merge([
            'type' => 'ONLINE',
            'platform' => $platform,
            'externalOrderId' => $externalOrderId,
            'items' => [['menuId' => $menuId, 'quantity' => $quantity]],
        ], $extra);
    }

    public function test_online_orders_are_paid_by_platform_and_reported_across_channels(): void
    {
        $menu = $this->menu(['price' => 25000]);
        $cashier = $this->staff('cashier')['token'];
        $admin = $this->staff()['token'];
        $waiter = $this->staff('waiter')['token'];
        $kitchen = $this->staff('kitchen')['token'];
        $shift = $this->as($cashier)->postJson('/api/v1/shifts', ['period' => 'MORNING', 'openingCash' => 100000])
            ->assertCreated()->json('data.id');

        // Dine-in lewat QR meja, dibayar tunai.
        $table = $this->openSession();
        $this->as($table['customerToken'])->postJson('/api/v1/orders', ['items' => [['menuId' => $menu['id'], 'quantity' => 1]]])->assertCreated();
        $this->as($table['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'CASH'])->assertOk();
        $this->as($cashier)->postJson("/api/v1/sessions/{$table['sessionId']}/close", ['shiftId' => $shift])->assertOk();

        // Bungkus dari kasir, dibayar online (Midtrans); konfirmasi manual non-tunai ditolak.
        $midtrans = $this->fakeMidtrans();
        $takeaway = $this->as($cashier)->postJson(self::PATH, ['type' => 'TAKEAWAY', 'items' => [['menuId' => $menu['id'], 'quantity' => 2]]])
            ->assertCreated()->json('data.session.id');
        $this->assertError($this->as($cashier)->postJson("/api/v1/sessions/{$takeaway}/close", ['shiftId' => $shift, 'paymentMethod' => 'E_WALLET']), 409, 'ONLINE_PAYMENT_REQUIRED');
        $this->as($cashier)->postJson("/api/v1/sessions/{$takeaway}/payment")->assertOk();
        $midtrans->status = 'settlement';
        $this->as($cashier)->postJson("/api/v1/sessions/{$takeaway}/payment/refresh")->assertOk()->assertJsonPath('data.status', 'PAID');

        // Pesanan online per platform: langsung lunas via PLATFORM dan masuk dapur.
        $this->as($cashier)->postJson(self::PATH, $this->online('GOFOOD', 'gf-001', $menu['id'], 2, ['commission' => 10000, 'customerName' => 'Budi', 'shiftId' => $shift]))
            ->assertCreated()
            ->assertJsonPath('data.session.channel', 'ONLINE')->assertJsonPath('data.session.status', 'CLOSED')
            ->assertJsonPath('data.order.platform', 'GOFOOD')->assertJsonPath('data.order.externalOrderId', 'GF-001')
            ->assertJsonPath('data.order.needsApproval', false)->assertJsonPath('data.order.tableNumber', null)
            ->assertJsonPath('data.payment.method', 'PLATFORM')->assertJsonPath('data.payment.totalAmount', 50000)
            ->assertJsonPath('data.payment.commission', 10000)->assertJsonPath('data.payment.netAmount', 40000)
            ->assertJsonPath('data.payment.shiftId', $shift);
        // ID eksternal unik per platform: sama di platform lain boleh.
        $this->as($cashier)->postJson(self::PATH, $this->online('GRABFOOD', 'GF-001', $menu['id']))
            ->assertCreated()->assertJsonPath('data.payment.commission', null)->assertJsonPath('data.payment.netAmount', null);
        $this->as($cashier)->postJson(self::PATH, $this->online('SHOPEEFOOD', 'SP-9', $menu['id'], 1, ['commission' => 5000]))->assertCreated();

        // Penolakan & validasi
        $this->assertError($this->as($cashier)->postJson(self::PATH, $this->online('GOFOOD', 'GF-001', $menu['id'])), 409, 'DUPLICATE_EXTERNAL_ORDER');
        $this->assertError($this->as($cashier)->postJson(self::PATH, $this->online('GOFOOD', '', $menu['id'])), 422, 'VALIDATION_ERROR');
        $this->assertError($this->as($cashier)->postJson(self::PATH, $this->online('GOJEK', 'X-1', $menu['id'])), 422, 'VALIDATION_ERROR');
        $this->assertError($this->as($cashier)->postJson(self::PATH, $this->online('GOFOOD', 'X-2', $menu['id'], 1, ['commission' => 30000])), 422, 'VALIDATION_ERROR');
        $this->assertError($this->as($cashier)->postJson(self::PATH, [
            'type' => 'TAKEAWAY', 'platform' => 'GOFOOD', 'items' => [['menuId' => $menu['id'], 'quantity' => 1]],
        ]), 422, 'VALIDATION_ERROR');
        $this->assertError($this->as($cashier)->postJson(self::PATH, ['type' => 'DINE_IN', 'items' => [['menuId' => $menu['id'], 'quantity' => 1]]]), 422, 'VALIDATION_ERROR');
        $this->assertError($this->as($waiter)->postJson(self::PATH, $this->online('GOFOOD', 'X-3', $menu['id'])), 403, 'FORBIDDEN');

        // Dapur melihat pesanan online beserta platformnya.
        $this->as($kitchen)->getJson('/api/v1/orders?status=PENDING')->assertOk()->assertJsonCount(5, 'data');

        // Kas shift hanya menghitung tunai; PLATFORM tetap tampil di ringkasan.
        $this->as($cashier)->getJson('/api/v1/shifts/current')->assertOk()
            ->assertJsonPath('data.sales.CASH', 25000)->assertJsonPath('data.sales.E_WALLET', 50000)
            ->assertJsonPath('data.sales.PLATFORM', 100000)->assertJsonPath('data.paymentCount', 5)
            ->assertJsonPath('data.expectedCash', 125000);

        $today = now()->format('Y-m-d');
        $report = "/api/v1/reports/daily?date={$today}";
        $this->as($admin)->getJson($report)->assertOk()
            ->assertJsonPath('data.totalSales', 175000)->assertJsonPath('data.paidSessions', 5)
            ->assertJsonPath('data.byChannel.DINE_IN.total', 25000)->assertJsonPath('data.byChannel.TAKEAWAY.total', 50000)
            ->assertJsonPath('data.byChannel.ONLINE.count', 3)->assertJsonPath('data.byChannel.ONLINE.total', 100000)
            ->assertJsonPath('data.byMethod.PLATFORM.total', 100000)
            ->assertJsonPath('data.byPlatform.GOFOOD.gross', 50000)->assertJsonPath('data.byPlatform.GOFOOD.commission', 10000)
            ->assertJsonPath('data.byPlatform.GOFOOD.net', 40000)
            ->assertJsonPath('data.byPlatform.GRABFOOD.unreconciled', 1)->assertJsonPath('data.byPlatform.GRABFOOD.net', 25000)
            ->assertJsonPath('data.byPlatform.SHOPEEFOOD.net', 20000)
            ->assertJsonPath('data.items.0.quantity', 7)
            ->assertJsonCount(5, 'data.payments');

        // Impor CSV: baris yang cocok dengan pesanan ONLINE hanya memperbarui komisi.
        $import = '/api/v1/reports/delivery/import';
        $csv = "order_id,date,gross,deductions\nGF-001,{$today},25000,5000\nGR-NEW,{$today},30000,3000\n";
        $this->as($admin)->postJson($import, ['provider' => 'GRABFOOD', 'csv' => $csv])->assertOk()
            ->assertJsonPath('data.added', 1)->assertJsonPath('data.reconciled', 1)->assertJsonPath('data.duplicates', 0);
        $this->as($admin)->postJson($import, ['provider' => 'GRABFOOD', 'csv' => $csv])->assertOk()
            ->assertJsonPath('data.added', 0)->assertJsonPath('data.reconciled', 0)->assertJsonPath('data.duplicates', 2);
        $this->as($admin)->getJson($report)->assertOk()
            ->assertJsonPath('data.totalSales', 175000)
            ->assertJsonPath('data.byPlatform.GRABFOOD.commission', 5000)->assertJsonPath('data.byPlatform.GRABFOOD.net', 20000)
            ->assertJsonPath('data.byPlatform.GRABFOOD.unreconciled', 0)
            ->assertJsonPath('data.delivery.byProvider.GRABFOOD.count', 1)->assertJsonPath('data.delivery.byProvider.GRABFOOD.net', 27000)
            ->assertJsonCount(1, 'data.delivery.sales');

        // Transaksi yang lebih dulu diimpor lalu diinput kasir tidak tercatat dua kali.
        $this->as($cashier)->postJson(self::PATH, $this->online('GRABFOOD', 'GR-NEW', $menu['id']))
            ->assertCreated()->assertJsonPath('data.payment.commission', 3000);
        $this->as($admin)->getJson($report)->assertOk()
            ->assertJsonPath('data.totalSales', 200000)
            ->assertJsonPath('data.byPlatform.GRABFOOD.count', 2)->assertJsonPath('data.byPlatform.GRABFOOD.commission', 8000)
            ->assertJsonPath('data.delivery.byProvider.GRABFOOD.count', 0)->assertJsonCount(0, 'data.delivery.sales');

        $stats = $this->app->make(DailyStatsRepository::class)->find($today);
        $this->assertSame(200000, $stats['totalSales']);
        $this->assertSame(6, $stats['paidSessions']);
    }

    public function test_online_order_requires_open_shift_and_is_atomic(): void
    {
        $menu = $this->menu(['price' => 25000]);
        $cashier = $this->staff('cashier')['token'];
        $order = $this->online('SHOPEEFOOD', 'SPX-1', $menu['id']);

        $this->assertError($this->as($cashier)->postJson(self::PATH, $order), 409, 'SHIFT_REQUIRED');
        $this->as($cashier)->getJson('/api/v1/orders')->assertOk()->assertJsonCount(0, 'data');

        $this->as($cashier)->postJson('/api/v1/shifts', ['period' => 'NIGHT', 'openingCash' => 0])->assertCreated();
        $this->as($cashier)->postJson(self::PATH, $order)->assertCreated()->assertJsonPath('data.payment.platform', 'SHOPEEFOOD');
        $this->assertError($this->as($cashier)->postJson(self::PATH, $order), 409, 'DUPLICATE_EXTERNAL_ORDER');
        $this->as($cashier)->getJson('/api/v1/orders')->assertOk()->assertJsonCount(1, 'data');

        // Pesanan online yang sudah lunas tidak bisa dibuka kembali.
        $session = $this->as($cashier)->getJson('/api/v1/sessions?status=CLOSED')->json('data.0.id');
        $this->assertError($this->as($cashier)->postJson("/api/v1/sessions/{$session}/reopen"), 409, 'INVALID_TRANSITION');
    }

    public function test_qa_regressions_void_online_cancel_ready_auto_close_and_csv_markup(): void
    {
        $menu = $this->menu(['price' => 24000]);
        $cashier = $this->staff('cashier')['token'];
        $kitchen = $this->staff('kitchen')['token'];
        $admin = $this->staff()['token'];
        $shift = $this->as($cashier)->postJson('/api/v1/shifts', ['period' => 'MORNING', 'openingCash' => 100000])
            ->assertCreated()->json('data.id');

        // #5: Dapur membatalkan pesanan bungkus kasir -> sesi otomatis CLOSED (tidak nyangkut Rp 0 di BILL_REQUESTED).
        $t1 = $this->as($cashier)->postJson(self::PATH, ['type' => 'TAKEAWAY', 'items' => [['menuId' => $menu['id'], 'quantity' => 1]]])->assertCreated();
        $this->as($kitchen)->patchJson("/api/v1/orders/{$t1->json('data.order.id')}/cancel")->assertOk();
        $this->as($cashier)->getJson('/api/v1/sessions?status=BILL_REQUESTED')->assertOk()->assertJsonCount(0, 'data');

        // #6: Kasir membatalkan pesanan bungkus yang sudah READY -> order ikut CANCELLED (hilang dari dapur).
        $t2 = $this->as($cashier)->postJson(self::PATH, ['type' => 'TAKEAWAY', 'items' => [['menuId' => $menu['id'], 'quantity' => 1]]])->assertCreated();
        $t2Ord = $t2->json('data.order.id');
        $this->as($kitchen)->patchJson("/api/v1/orders/{$t2Ord}/status", ['status' => 'PREPARING'])->assertOk();
        $this->as($kitchen)->patchJson("/api/v1/orders/{$t2Ord}/status", ['status' => 'READY'])->assertOk();
        $this->as($cashier)->postJson("/api/v1/cashier/orders/{$t2->json('data.session.id')}/cancel")->assertOk();
        $this->as($kitchen)->getJson('/api/v1/orders?status=READY')->assertOk()->assertJsonCount(0, 'data');

        // #2 & #9: Pesanan online dengan spasi + # + / diterima, lalu bisa di-void dan membalik stats + shift.
        $on = $this->as($cashier)->postJson(self::PATH, $this->online('GOFOOD', '  #GF/2026-01  ', $menu['id'], 1, ['shiftId' => $shift]))->assertCreated();
        $this->assertSame('#GF/2026-01', $on->json('data.order.externalOrderId'));
        $this->as($cashier)->postJson("/api/v1/cashier/orders/{$on->json('data.session.id')}/void", ['reason' => 'Salah input'])->assertOk();
        $this->as($kitchen)->getJson('/api/v1/orders?status=PENDING,PREPARING,READY')->assertOk()->assertJsonCount(0, 'data');
        $this->as($cashier)->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('data.sales.PLATFORM', 0)->assertJsonPath('data.paymentCount', 0);

        // #4: CSV markup (gross > POS price, deductions > POS price) tidak menghasilkan netAmount negatif.
        $today = now()->format('Y-m-d');
        $csv = "order_id,date,gross,deductions\n#GF/MARKUP-1,{$today},120000,44000\n";
        $this->as($admin)->postJson('/api/v1/reports/delivery/import', ['provider' => 'GOFOOD', 'csv' => $csv])->assertOk();
        $mk = $this->as($cashier)->postJson(self::PATH, $this->online('GOFOOD', '#GF/MARKUP-1', $menu['id'], 1, ['shiftId' => $shift]))->assertCreated();
        $this->assertSame(76000, $mk->json('data.payment.netAmount'));
        $this->as($admin)->getJson("/api/v1/reports/daily?date={$today}")->assertOk()->assertJsonPath('data.byPlatform.GOFOOD.net', 76000);
    }
}
