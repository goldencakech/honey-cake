<?php

namespace Tests\Feature;

class RbacTest extends FeatureTestCase
{
    /** TC-RBAC-01 */
    public function test_waiter_cannot_create_menu(): void
    {
        $waiter = $this->staff('waiter');

        $this->assertError(
            $this->as($waiter['token'])->postJson('/api/v1/menus', [
                'name' => 'Es Teh', 'categoryId' => $this->category()['id'], 'price' => 10000,
            ]),
            403,
            'FORBIDDEN',
        );
    }

    public function test_admin_can_access_all_staff_endpoints(): void
    {
        $admin = $this->staff('admin');

        $this->as($admin['token'])->getJson('/api/v1/tables')->assertOk();
        $this->as($admin['token'])->getJson('/api/v1/dashboard/summary')->assertOk();
        $this->as($admin['token'])->getJson('/api/v1/orders')->assertOk();
        $this->as($admin['token'])->getJson('/api/v1/users')->assertOk();
    }

    public function test_customer_token_cannot_access_staff_endpoints_and_vice_versa(): void
    {
        $session = $this->openSession();

        $this->assertError($this->as($session['customerToken'])->getJson('/api/v1/orders'), 403, 'FORBIDDEN');
        $this->assertError($this->as($session['customerToken'])->getJson('/api/v1/auth/me'), 403, 'FORBIDDEN');

        $staff = $this->staff('cashier');
        $this->assertError($this->as($staff['token'])->getJson('/api/v1/orders/mine'), 403, 'FORBIDDEN');
    }

    public function test_customer_of_session_a_cannot_read_session_b_orders(): void
    {
        $menu = $this->menu();
        $waiter = $this->staff('waiter')['token'];
        $a = $this->openSession($this->table(1), $waiter);
        $b = $this->openSession($this->table(2), $waiter);

        $this->as($a['customerToken'])->postJson('/api/v1/orders', ['items' => [['menuId' => $menu['id'], 'quantity' => 1]]])->assertCreated();

        $this->as($b['customerToken'])->getJson('/api/v1/orders/mine')
            ->assertOk()
            ->assertJsonPath('data.session.tableNumber', 2)
            ->assertJsonCount(0, 'data.orders');
    }
}
