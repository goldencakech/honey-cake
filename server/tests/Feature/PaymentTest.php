<?php

namespace Tests\Feature;

use App\Repositories\DailyStatsRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\TableRepository;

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

        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'E_WALLET'])
            ->assertOk()->assertJsonPath('data.paymentInfo.title', 'QRIS / E-Wallet');

        $this->as($cashier['token'])->getJson('/api/v1/sessions?status=BILL_REQUESTED&withOrders=1')
            ->assertOk()->assertJsonPath('data.0.total', 90000)->assertJsonPath('data.0.undeliveredCount', 1);

        $this->assertError($this->as($cashier['token'])->postJson("/api/v1/sessions/{$session['sessionId']}/close"), 409, 'SHIFT_REQUIRED');
        $shiftId = $this->as($cashier['token'])->postJson('/api/v1/shifts', ['period' => 'MORNING', 'openingCash' => 100000])
            ->assertCreated()->json('data.id');

        $this->as($cashier['token'])->postJson("/api/v1/sessions/{$session['sessionId']}/close")
            ->assertOk()
            ->assertJsonPath('data.session.status', 'CLOSED')
            ->assertJsonPath('data.payment.totalAmount', 90000)
            ->assertJsonPath('data.payment.method', 'E_WALLET')
            ->assertJsonPath('data.payment.shiftId', $shiftId);
        $this->as($cashier['token'])->getJson('/api/v1/shifts/current')->assertOk()
            ->assertJsonPath('data.sales.E_WALLET', 90000)->assertJsonPath('data.expectedCash', 100000);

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
}
