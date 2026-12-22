<?php

namespace Tests\Feature;

use App\Repositories\DailyStatsRepository;

/** Serah terima pesanan bungkus (diambil pelanggan) dan online (diserahkan ke driver). */
class HandoverTest extends FeatureTestCase
{
    private function handover(string $orderId): string
    {
        return "/api/v1/orders/{$orderId}/handover";
    }

    private function ready(string $token, string $orderId): void
    {
        $this->as($token)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'PREPARING'])->assertOk();
        $this->as($token)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'READY'])->assertOk();
    }

    public function test_takeaway_is_handed_over_with_pickup_code_before_and_after_payment(): void
    {
        $menu = $this->menu(['price' => 20000]);
        $cashier = $this->staff('cashier')['token'];
        $kitchen = $this->staff('kitchen')['token'];
        $shift = $this->as($cashier)->postJson('/api/v1/shifts', ['period' => 'MORNING', 'openingCash' => 0])->assertCreated()->json('data.id');
        $takeaway = ['type' => 'TAKEAWAY', 'items' => [['menuId' => $menu['id'], 'quantity' => 1]]];

        // Pesanan pertama: bungkus belum dibayar ditolak serah terima (409 SESSION_NOT_PAID),
        // baru boleh diserahkan setelah lunas dengan kode ambil yang cocok.
        $first = $this->as($cashier)->postJson('/api/v1/cashier/orders', $takeaway)->assertCreated();
        $orderId = $first->json('data.order.id');
        $sessionId = $first->json('data.session.id');
        $code = $first->json('data.session.pickupCode');

        $this->assertError($this->as($kitchen)->patchJson($this->handover($orderId), ['pickupCode' => $code]), 409, 'INVALID_TRANSITION');
        $this->as($kitchen)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'PREPARING'])->assertOk();
        $this->assertError($this->as($kitchen)->patchJson($this->handover($orderId), ['pickupCode' => $code]), 409, 'INVALID_TRANSITION');
        $this->as($kitchen)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'READY'])->assertOk();

        // Bungkus belum lunas tidak boleh diserahkan.
        $this->assertError($this->as($kitchen)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'DELIVERED']), 409, 'INVALID_TRANSITION');
        $this->assertError($this->as($kitchen)->patchJson($this->handover($orderId), ['pickupCode' => $code]), 409, 'SESSION_NOT_PAID');
        $this->as($kitchen)->getJson("/api/v1/orders?status=READY")->assertOk()->assertJsonCount(1, 'data');

        // Setelah dibayar, kode salah tetap 422 dan kode cocok berhasil DELIVERED.
        $this->as($cashier)->postJson("/api/v1/sessions/{$sessionId}/close", ['shiftId' => $shift, 'paymentMethod' => 'CASH'])->assertOk();
        $this->assertError($this->as($kitchen)->patchJson($this->handover($orderId), ['pickupCode' => 'ZZZZZZ']), 422, 'PICKUP_CODE_MISMATCH');
        $this->as($kitchen)->patchJson($this->handover($orderId), ['pickupCode' => strtolower($code)])->assertOk()
            ->assertJsonPath('data.orderStatus', 'DELIVERED')->assertJsonCount(4, 'data.statusHistory')
            ->assertJsonPath('data.statusHistory.3.status', 'DELIVERED');
        $this->assertError($this->as($kitchen)->patchJson($this->handover($orderId)), 409, 'INVALID_TRANSITION');
        $this->as($kitchen)->getJson('/api/v1/orders?status=PENDING,PREPARING,READY')->assertOk()->assertJsonCount(0, 'data');

        // Pesanan kedua: dibayar dulu, lalu diserahkan kasir tanpa kode.
        $second = $this->as($cashier)->postJson('/api/v1/cashier/orders', $takeaway)->assertCreated();
        $secondOrder = $second->json('data.order.id');
        $midtrans = $this->fakeMidtrans();
        $this->as($cashier)->postJson("/api/v1/sessions/{$second->json('data.session.id')}/payment")->assertOk();
        $midtrans->status = 'settlement';
        $this->as($cashier)->postJson("/api/v1/sessions/{$second->json('data.session.id')}/payment/refresh")->assertOk()->assertJsonPath('data.status', 'PAID');
        $this->ready($kitchen, $secondOrder);

        $before = $this->snapshot($cashier);
        $this->as($cashier)->patchJson($this->handover($secondOrder))->assertOk()->assertJsonPath('data.orderStatus', 'DELIVERED');
        $this->assertSame($before, $this->snapshot($cashier));
        $this->assertSame(40000, $before['shift']['sales']['CASH'] + $before['shift']['sales']['E_WALLET']);
    }

    public function test_paid_online_order_is_handed_to_driver_and_dine_in_is_unchanged(): void
    {
        $menu = $this->menu(['price' => 25000]);
        $cashier = $this->staff('cashier')['token'];
        $kitchen = $this->staff('kitchen')['token'];
        $waiter = $this->staff('waiter')['token'];
        $admin = $this->staff()['token'];
        $this->as($cashier)->postJson('/api/v1/shifts', ['period' => 'MORNING', 'openingCash' => 0])->assertCreated();

        $online = $this->as($cashier)->postJson('/api/v1/cashier/orders', [
            'type' => 'ONLINE', 'platform' => 'GOFOOD', 'externalOrderId' => 'GF-77', 'commission' => 5000,
            'items' => [['menuId' => $menu['id'], 'quantity' => 2]],
        ])->assertCreated()->assertJsonPath('data.session.status', 'CLOSED');
        $orderId = $online->json('data.order.id');
        $this->assertError($this->as($cashier)->patchJson($this->handover($orderId)), 409, 'INVALID_TRANSITION');
        $this->ready($kitchen, $orderId);

        $before = $this->snapshot($cashier);
        // Kode ambil tidak berlaku untuk online (driver membawa ID pesanan platform).
        $this->as($cashier)->patchJson($this->handover($orderId), ['pickupCode' => 'ABCDEF'])->assertOk()
            ->assertJsonPath('data.orderStatus', 'DELIVERED')->assertJsonCount(4, 'data.statusHistory');
        $this->assertSame($before, $this->snapshot($cashier));
        $this->assertError($this->as($kitchen)->patchJson($this->handover($orderId)), 409, 'INVALID_TRANSITION');
        $this->as($admin)->getJson('/api/v1/reports/daily?date='.now()->format('Y-m-d'))->assertOk()
            ->assertJsonPath('data.totalSales', 50000)->assertJsonPath('data.byPlatform.GOFOOD.net', 45000);

        // Dine-in: tetap lewat "Tandai diantar" (status), bukan handover.
        $table = $this->openSession();
        $dineIn = $this->as($table['customerToken'])->postJson('/api/v1/orders', ['items' => [['menuId' => $menu['id'], 'quantity' => 1]]])
            ->assertCreated()->json('data.orderId');
        $this->ready($kitchen, $dineIn);
        $this->assertError($this->as($kitchen)->patchJson($this->handover($dineIn)), 409, 'INVALID_TRANSITION');
        $this->as($waiter)->patchJson("/api/v1/orders/{$dineIn}/status", ['status' => 'DELIVERED'])->assertOk()
            ->assertJsonPath('data.orderStatus', 'DELIVERED');

        // Pelanggan (JWT customer) tidak boleh menyerahkan pesanan.
        $this->assertError($this->as($table['customerToken'])->patchJson($this->handover($orderId)), 403, 'FORBIDDEN');
    }

    /** Ringkasan uang yang tidak boleh berubah karena serah terima. */
    private function snapshot(string $cashier): array
    {
        $shift = $this->as($cashier)->getJson('/api/v1/shifts/current')->assertOk()->json('data');
        $stats = $this->app->make(DailyStatsRepository::class)->find(now()->format('Y-m-d'));

        return [
            'shift' => ['sales' => $shift['sales'], 'paymentCount' => $shift['paymentCount'], 'expectedCash' => $shift['expectedCash']],
            'stats' => ['totalSales' => $stats['totalSales'] ?? null, 'paidSessions' => $stats['paidSessions'] ?? null],
        ];
    }
}
