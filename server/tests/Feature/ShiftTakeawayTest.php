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

        $sale = $this->flushHeaders()->postJson('/api/v1/sessions/takeaway')->assertCreated()
            ->assertJsonPath('data.session.channel', 'TAKEAWAY')->assertJsonPath('data.session.tableNumber', null);
        $session = $sale->json('data.session');
        $customer = $sale->json('data.accessToken');
        $order = $this->as($customer)->postJson('/api/v1/orders', ['items' => [['menuId' => $menu['id'], 'quantity' => 1]]])
            ->assertCreated()->assertJsonPath('data.needsApproval', true)->json('data.orderId');
        $bill = ['paymentMethod' => 'CASH'];
        $this->assertError($this->as($customer)->postJson('/api/v1/sessions/current/bill-request', $bill), 409, 'ORDER_APPROVAL_REQUIRED');
        $this->as($waiter)->patchJson("/api/v1/orders/{$order}/approve")->assertOk()
            ->assertJsonPath('data.pickupCode', $session['pickupCode']);
        $this->as($customer)->postJson('/api/v1/sessions/current/bill-request', $bill)->assertOk();
        $this->as($morning)->getJson('/api/v1/dashboard/summary')->assertOk()->assertJsonPath('data.activeTables', 0);

        $close = "/api/v1/sessions/{$session['id']}/close";
        $this->assertError($this->as($night)->postJson($close), 403, 'FORBIDDEN');
        $this->assertError($this->as($morning)->postJson($close, ['shiftId' => $shift, 'expectedTotal' => 19000]), 409, 'BILL_CHANGED');
        $this->as($morning)->postJson($close, ['shiftId' => $shift])->assertOk()
            ->assertJsonPath('data.payment.channel', 'TAKEAWAY')->assertJsonPath('data.payment.totalAmount', 20000);
        $this->assertError($this->as($morning)->postJson($close, ['shiftId' => $shift]), 409, 'INVALID_TRANSITION');
        $this->assertError($this->as($waiter)->patchJson("/api/v1/orders/{$order}/cancel"), 409, 'ORDER_ALREADY_PAID');
        $this->as($customer)->getJson('/api/v1/sessions/current')->assertGone()->assertJsonPath('error.details.session.0', 'paid');

        $this->as($morning)->postJson("/api/v1/shifts/{$shift}/close", ['actualCash' => 64000])->assertUnprocessable();
        $this->as($morning)->postJson("/api/v1/shifts/{$shift}/close", ['actualCash' => 64000, 'note' => 'Selisih uang kembalian'])
            ->assertOk()->assertJsonPath('data.expectedCash', 65000)->assertJsonPath('data.difference', -1000);
        $this->as($night)->postJson('/api/v1/shifts', ['period' => 'NIGHT', 'openingCash' => 60000])->assertUnprocessable();
        $this->as($night)->postJson('/api/v1/shifts', ['period' => 'NIGHT', 'openingCash' => 60000, 'note' => 'Setor Rp4.000'])
            ->assertCreated()->assertJsonPath('data.sales.CASH', 0)->assertJsonPath('data.cashExpenses', 0)
            ->assertJsonPath('data.previousActualCash', 64000)->assertJsonPath('data.handoverDifference', -4000);
        $this->as($night)->getJson("/api/v1/shifts/{$shift}")->assertOk()->assertJsonCount(2, 'data.expenses')
            ->assertJsonCount(1, 'data.payments')->assertJsonPath('data.shift.nonCashExpenses', 9000);
    }
}
