<?php

namespace Tests\Feature;

use Illuminate\Support\Str;

class ShiftTakeawayTest extends FeatureTestCase
{
    public function test_takeaway_payment_and_expenses_stay_with_the_right_shift(): void
    {
        $menu = $this->menu(['price' => 20000]);
        $morning = $this->staff('cashier')['token'];
        $night = $this->staff('cashier')['token'];
        $waiter = $this->staff('waiter')['token'];
        $shiftInput = ['period' => 'MORNING', 'openingCash' => 50000];
        $shift = $this->as($morning)->postJson('/api/v1/shifts', $shiftInput)->assertCreated()->json('data.id');
        $this->assertError($this->as($night)->postJson('/api/v1/shifts', $shiftInput), 409, 'SHIFT_ALREADY_OPEN');
        $expense = ['requestId' => (string) Str::uuid(), 'description' => 'Beli kemasan', 'amount' => 5000, 'method' => 'CASH'];
        $this->as($morning)->postJson("/api/v1/shifts/{$shift}/expenses", $expense)->assertCreated();
        $this->as($morning)->postJson("/api/v1/shifts/{$shift}/expenses", $expense)->assertCreated();
        $this->as($morning)->postJson("/api/v1/shifts/{$shift}/expenses", array_replace($expense, [
            'requestId' => (string) Str::uuid(), 'amount' => 9000, 'method' => 'NON_CASH',
        ]))->assertCreated();

        // Bungkus dibuat kasir: langsung masuk dapur tanpa persetujuan, menunggu bayar di kasir.
        $sale = $this->as($morning)->postJson('/api/v1/cashier/orders', [
            'type' => 'TAKEAWAY', 'customerName' => 'Rina', 'items' => [['menuId' => $menu['id'], 'quantity' => 1]],
        ])->assertCreated()
            ->assertJsonPath('data.session.channel', 'TAKEAWAY')->assertJsonPath('data.session.tableNumber', null)
            ->assertJsonPath('data.session.status', 'BILL_REQUESTED')->assertJsonPath('data.order.needsApproval', false)
            ->assertJsonPath('data.order.customerName', 'Rina')->assertJsonPath('data.payment', null);
        $session = $sale->json('data.session');
        $order = $sale->json('data.order.id');
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{6}$/', $session['pickupCode']);
        $this->as($waiter)->getJson('/api/v1/orders?status=PENDING')->assertOk()
            ->assertJsonPath('data.0.pickupCode', $session['pickupCode'])->assertJsonPath('data.0.channel', 'TAKEAWAY');
        $this->as($morning)->getJson('/api/v1/dashboard/summary')->assertOk()->assertJsonPath('data.activeTables', 0);
        $this->assertError($this->as($morning)->postJson("/api/v1/sessions/{$session['id']}/reopen"), 409, 'INVALID_TRANSITION');

        $close = "/api/v1/sessions/{$session['id']}/close";
        $this->assertError($this->as($night)->postJson($close), 403, 'FORBIDDEN');
        $this->assertError($this->as($morning)->postJson($close, ['shiftId' => $shift, 'paymentMethod' => 'PLATFORM']), 422, 'VALIDATION_ERROR');
        $this->assertError($this->as($morning)->postJson($close, ['shiftId' => $shift, 'expectedTotal' => 19000]), 409, 'BILL_CHANGED');
        $this->as($morning)->postJson($close, ['shiftId' => $shift, 'paymentMethod' => 'CASH'])->assertOk()
            ->assertJsonPath('data.payment.channel', 'TAKEAWAY')->assertJsonPath('data.payment.totalAmount', 20000)
            ->assertJsonPath('data.payment.customerName', 'Rina');
        $this->assertError($this->as($morning)->postJson($close, ['shiftId' => $shift]), 409, 'INVALID_TRANSITION');
        $this->assertError($this->as($waiter)->patchJson("/api/v1/orders/{$order}/cancel"), 409, 'ORDER_ALREADY_PAID');

        $this->as($morning)->postJson("/api/v1/shifts/{$shift}/close", ['actualCash' => 64000])->assertUnprocessable();
        $this->as($morning)->postJson("/api/v1/shifts/{$shift}/close", ['actualCash' => 64000, 'note' => 'Selisih uang kembalian'])
            ->assertOk()->assertJsonPath('data.expectedCash', 65000)->assertJsonPath('data.difference', -1000);
        $this->as($night)->postJson('/api/v1/shifts', ['period' => 'NIGHT', 'openingCash' => 60000])->assertUnprocessable();
        $this->as($night)->postJson('/api/v1/shifts', ['period' => 'NIGHT', 'openingCash' => 60000, 'note' => 'Setor Rp4.000'])
            ->assertCreated()->assertJsonPath('data.sales.CASH', 0)->assertJsonPath('data.sales.PLATFORM', 0)
            ->assertJsonPath('data.cashExpenses', 0)
            ->assertJsonPath('data.previousActualCash', 64000)->assertJsonPath('data.handoverDifference', -4000);
        $this->as($night)->getJson("/api/v1/shifts/{$shift}")->assertOk()->assertJsonCount(2, 'data.expenses')
            ->assertJsonCount(1, 'data.payments')->assertJsonPath('data.shift.nonCashExpenses', 9000);
    }

    public function test_cashier_can_cancel_unpaid_takeaway(): void
    {
        $menu = $this->menu();
        $cashier = $this->staff('cashier')['token'];
        $kitchen = $this->staff('kitchen')['token'];
        $items = ['type' => 'TAKEAWAY', 'items' => [['menuId' => $menu['id'], 'quantity' => 2]]];

        $created = $this->as($cashier)->postJson('/api/v1/cashier/orders', $items)->assertCreated();
        $sessionId = $created->json('data.session.id');
        $orderId = $created->json('data.order.id');
        $this->as($kitchen)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'PREPARING'])->assertOk();
        $this->assertError($this->as($kitchen)->postJson("/api/v1/cashier/orders/{$sessionId}/cancel"), 403, 'FORBIDDEN');

        $this->as($cashier)->postJson("/api/v1/cashier/orders/{$sessionId}/cancel")->assertOk()->assertJsonPath('data.status', 'CLOSED');
        $this->as($cashier)->getJson("/api/v1/sessions/{$sessionId}")->assertOk()
            ->assertJsonPath('data.orders.0.orderStatus', 'CANCELLED')->assertJsonPath('data.total', 0);
        $this->as($cashier)->getJson('/api/v1/sessions?status=BILL_REQUESTED')->assertOk()->assertJsonCount(0, 'data');
        $this->assertError($this->as($cashier)->postJson("/api/v1/cashier/orders/{$sessionId}/cancel"), 409, 'INVALID_TRANSITION');

        // Sesi meja (QR) tidak bisa dibatalkan lewat endpoint kasir.
        $table = $this->openSession();
        $this->assertError($this->as($cashier)->postJson("/api/v1/cashier/orders/{$table['sessionId']}/cancel"), 409, 'INVALID_TRANSITION');
    }

    public function test_public_takeaway_is_disabled_by_default_and_flag_restores_it(): void
    {
        $menu = $this->menu(['price' => 20000]);
        $waiter = $this->staff('waiter')['token'];
        $this->assertError($this->postJson('/api/v1/sessions/takeaway'), 404, 'NOT_FOUND');

        config(['honeycake.session.public_takeaway' => true]);
        $sale = $this->postJson('/api/v1/sessions/takeaway')->assertCreated()->assertJsonPath('data.session.channel', 'TAKEAWAY');
        $customer = $sale->json('data.accessToken');
        $order = $this->as($customer)->postJson('/api/v1/orders', ['items' => [['menuId' => $menu['id'], 'quantity' => 1]]])
            ->assertCreated()->assertJsonPath('data.needsApproval', true)->json('data.orderId');
        $bill = ['paymentMethod' => 'CASH'];
        $this->assertError($this->as($customer)->postJson('/api/v1/sessions/current/bill-request', $bill), 409, 'ORDER_APPROVAL_REQUIRED');
        $this->as($waiter)->patchJson("/api/v1/orders/{$order}/approve")->assertOk();
        $this->assertError($this->as($customer)->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'PLATFORM']), 422, 'VALIDATION_ERROR');
        $this->as($customer)->postJson('/api/v1/sessions/current/bill-request', $bill)->assertOk();
    }
}
