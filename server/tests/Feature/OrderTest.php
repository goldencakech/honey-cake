<?php

namespace Tests\Feature;

use App\Repositories\OrderRepository;

class OrderTest extends FeatureTestCase
{
    /** TC-ORD-01: pesanan berkali-kali dengan varian, harga dari database. */
    public function test_repeat_orders_with_variants_use_database_prices(): void
    {
        $cake = $this->menu();
        $session = $this->openSession();

        $first = $this->as($session['customerToken'])->postJson('/api/v1/orders', ['items' => [[
            'menuId' => $cake['id'],
            'quantity' => 2,
            'notes' => 'Potong jadi dua bagian',
            'variants' => [['name' => 'Ukuran', 'label' => 'Large']],
        ]]])->assertCreated()->assertJsonPath('data.subtotal', 90000)->assertJsonPath('data.orderStatus', 'PENDING');

        // Pesanan susulan
        $this->as($session['customerToken'])->postJson('/api/v1/orders', ['items' => [[
            'menuId' => $cake['id'], 'quantity' => 1,
        ]]])->assertCreated()->assertJsonPath('data.subtotal', 35000);

        $order = $this->app->make(OrderRepository::class)->find($first->json('data.orderId'));
        $this->assertSame(35000, $order['orderItems'][0]['unitPrice']);
        $this->assertSame('Large', $order['orderItems'][0]['selectedVariants'][0]['label']);
        $this->assertSame(5, $order['tableNumber']);

        $this->as($session['customerToken'])->getJson('/api/v1/orders/mine')
            ->assertOk()->assertJsonCount(2, 'data.orders')->assertJsonPath('data.total', 125000);
    }

    public function test_price_and_table_number_in_body_are_rejected(): void
    {
        $cake = $this->menu();
        $session = $this->openSession();

        $this->assertError($this->as($session['customerToken'])->postJson('/api/v1/orders', [
            'items' => [['menuId' => $cake['id'], 'quantity' => 1]],
            'tableNumber' => 9,
        ]), 422, 'VALIDATION_ERROR');

        // Field harga di dalam item diabaikan: subtotal tetap dari database.
        $this->as($session['customerToken'])->postJson('/api/v1/orders', [
            'items' => [['menuId' => $cake['id'], 'quantity' => 1, 'price' => 1, 'unitPrice' => 1]],
        ])->assertCreated()->assertJsonPath('data.subtotal', 35000);
    }

    public function test_unavailable_menu_or_unknown_variant_rejected(): void
    {
        $cake = $this->menu();
        $soldOut = $this->menu(['name' => 'Croissant', 'isAvailable' => false, 'categoryId' => $cake['categoryId']]);
        $session = $this->openSession();

        $this->assertError($this->as($session['customerToken'])->postJson('/api/v1/orders', [
            'items' => [['menuId' => $soldOut['id'], 'quantity' => 1]],
        ]), 422, 'VALIDATION_ERROR');

        $this->assertError($this->as($session['customerToken'])->postJson('/api/v1/orders', [
            'items' => [['menuId' => $cake['id'], 'quantity' => 1, 'variants' => [['name' => 'Ukuran', 'label' => 'Jumbo']]]],
        ]), 422, 'VALIDATION_ERROR');
    }

    /** TC-ORD-02 */
    public function test_order_after_bill_request_is_locked(): void
    {
        $cake = $this->menu();
        $session = $this->openSession();
        $items = ['items' => [['menuId' => $cake['id'], 'quantity' => 1]]];

        $this->as($session['customerToken'])->postJson('/api/v1/orders', $items)->assertCreated();
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'E_WALLET'])->assertOk();

        $this->assertError($this->as($session['customerToken'])->postJson('/api/v1/orders', $items), 403, 'SESSION_LOCKED');
    }

    /** TC-ORD-03 */
    public function test_invalid_status_transition_returns_409(): void
    {
        $cake = $this->menu();
        $session = $this->openSession();
        $kitchen = $this->staff('kitchen')['token'];
        $waiter = $this->staff('waiter')['token'];

        $orderId = $this->as($session['customerToken'])->postJson('/api/v1/orders', ['items' => [['menuId' => $cake['id'], 'quantity' => 1]]])
            ->json('data.orderId');

        $this->assertError($this->as($kitchen)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'READY']), 409, 'INVALID_TRANSITION');

        $this->as($kitchen)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'PREPARING'])->assertOk();
        $this->as($kitchen)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'READY'])->assertOk();
        $this->as($waiter)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'DELIVERED'])
            ->assertOk()->assertJsonCount(4, 'data.statusHistory');

        // DELIVERED -> PENDING tidak sah (PENDING bahkan bukan target valid)
        $this->assertError($this->as($waiter)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'PENDING']), 422, 'VALIDATION_ERROR');
        $this->assertError($this->as($waiter)->patchJson("/api/v1/orders/{$orderId}/cancel"), 409, 'INVALID_TRANSITION');
    }

    public function test_first_order_approval_flow(): void
    {
        $cake = $this->menu();
        $waiter = $this->staff('waiter')['token'];
        $table = $this->table();

        $qr = $this->as($waiter)->postJson("/api/v1/tables/{$table['id']}/sessions", ['requiresFirstOrderApproval' => true])
            ->assertCreated()->json('data.token');
        $customer = $this->flushHeaders()->postJson('/api/v1/sessions/enter', ['token' => $qr])->json('data.accessToken');

        $orderId = $this->as($customer)->postJson('/api/v1/orders', ['items' => [['menuId' => $cake['id'], 'quantity' => 1]]])
            ->assertCreated()->assertJsonPath('data.needsApproval', true)->json('data.orderId');

        $this->assertError($this->as($waiter)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'PREPARING']), 409, 'INVALID_TRANSITION');
        $this->as($waiter)->patchJson("/api/v1/orders/{$orderId}/approve")->assertOk()->assertJsonPath('data.needsApproval', false);
        $this->as($waiter)->patchJson("/api/v1/orders/{$orderId}/status", ['status' => 'PREPARING'])->assertOk();

        // Pesanan kedua tidak perlu persetujuan
        $this->as($customer)->postJson('/api/v1/orders', ['items' => [['menuId' => $cake['id'], 'quantity' => 1]]])
            ->assertJsonPath('data.needsApproval', false);
    }

    public function test_staff_can_filter_orders_by_status_and_table(): void
    {
        $cake = $this->menu();
        $waiter = $this->staff('waiter')['token'];
        $s1 = $this->openSession($this->table(1), $waiter);
        $s2 = $this->openSession($this->table(2), $waiter);
        $item = ['items' => [['menuId' => $cake['id'], 'quantity' => 1]]];

        $this->as($s1['customerToken'])->postJson('/api/v1/orders', $item);
        $this->as($s2['customerToken'])->postJson('/api/v1/orders', $item);
        $id = $this->as($s2['customerToken'])->postJson('/api/v1/orders', $item)->json('data.orderId');
        $this->as($waiter)->patchJson("/api/v1/orders/{$id}/cancel")->assertOk();

        $this->as($waiter)->getJson('/api/v1/orders?tableNumber=2')->assertJsonCount(2, 'data');
        $this->as($waiter)->getJson('/api/v1/orders?status=PENDING')->assertJsonCount(2, 'data');
        $this->as($waiter)->getJson('/api/v1/orders?status=CANCELLED&tableNumber=2')->assertJsonCount(1, 'data');
        $this->as($waiter)->getJson('/api/v1/orders?from='.now()->format('Y-m-d').'&to='.now()->format('Y-m-d'))->assertJsonCount(3, 'data');
    }
}
