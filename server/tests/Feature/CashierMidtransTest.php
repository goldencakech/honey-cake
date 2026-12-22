<?php

namespace Tests\Feature;

use App\Repositories\DailyStatsRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\SessionRepository;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/** "Pembayaran Online" yang dimulai kasir (bungkus & makan di tempat). */
class CashierMidtransTest extends FeatureTestCase
{
    private string $cashier;

    private string $shift;

    private function openShift(): void
    {
        $this->cashier = $this->staff('cashier')['token'];
        $this->shift = $this->as($this->cashier)->postJson('/api/v1/shifts', ['period' => 'MORNING', 'openingCash' => 50000])
            ->assertCreated()->json('data.id');
    }

    private function takeaway(string $menuId): array
    {
        return $this->as($this->cashier)->postJson('/api/v1/cashier/orders', [
            'type' => 'TAKEAWAY', 'items' => [['menuId' => $menuId, 'quantity' => 1]],
        ])->assertCreated()->json('data');
    }

    private function dineIn(string $menuId, string $method): array
    {
        $session = $this->openSession();
        $this->as($session['customerToken'])->postJson('/api/v1/orders', ['items' => [['menuId' => $menuId, 'quantity' => 1]]])->assertCreated();
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => $method])->assertOk();

        return $session;
    }

    private function payment(string $sessionId, string $action = ''): TestResponse
    {
        return $this->as($this->cashier)->postJson("/api/v1/sessions/{$sessionId}/payment{$action}");
    }

    private function sessionDoc(string $id): array
    {
        return $this->app->make(SessionRepository::class)->find($id);
    }

    /** @return list<array> */
    private function attempts(string $sessionId): array
    {
        $repository = $this->app->make(PaymentRepository::class);

        return $repository->get($repository->query()->where('sessionId', '==', $sessionId));
    }

    public function test_takeaway_is_settled_once_into_shift_and_daily_stats(): void
    {
        $menu = $this->menu();
        $midtrans = $this->fakeMidtrans();
        $this->openShift();
        $sale = $this->takeaway($menu['id']);
        $id = $sale['session']['id'];

        $this->payment($id, '/refresh')->assertOk()->assertJsonPath('data.status', 'NONE');
        $link = $this->payment($id)->assertOk()->assertJsonPath('data.status', 'PENDING')->json('data.redirectUrl');
        // Menekan lagi memakai token Snap yang sama.
        $this->payment($id)->assertOk()->assertJsonPath('data.redirectUrl', $link);
        $this->assertSame(1, $midtrans->created);
        $this->as($this->cashier)->getJson('/api/v1/sessions?status=BILL_REQUESTED&withOrders=1')->assertOk()
            ->assertJsonPath('data.0.onlinePayment.redirectUrl', $link)->assertJsonPath('data.0.onlinePayment.startedByStaff', true);

        // Pelanggan belum memilih metode (Midtrans 404), lalu menunggu: tetap PENDING.
        $this->payment($id, '/refresh')->assertOk()->assertJsonPath('data.status', 'PENDING');
        $midtrans->status = 'pending';
        $this->payment($id, '/refresh')->assertOk()->assertJsonPath('data.status', 'PENDING');

        // Selama menunggu: tunai dan pembatalan pesanan ditolak.
        $this->assertError($this->as($this->cashier)->postJson("/api/v1/sessions/{$id}/close", ['paymentMethod' => 'CASH', 'shiftId' => $this->shift]), 409, 'PAYMENT_PENDING');
        $this->assertError($this->as($this->cashier)->postJson("/api/v1/cashier/orders/{$id}/cancel"), 409, 'PAYMENT_PENDING');

        $midtrans->status = 'settlement';
        $this->payment($id, '/refresh')->assertOk()->assertJsonPath('data.status', 'PAID');
        // Polling susulan, klik ulang, dan notifikasi terlambat tidak mencatat dua kali.
        $this->payment($id, '/refresh')->assertOk()->assertJsonPath('data.status', 'PAID');
        $this->payment($id)->assertOk()->assertJsonPath('data.status', 'PAID');
        $paid = $this->attempts($id);
        $this->assertCount(1, $paid);
        $orderId = $paid[0]['providerOrderId'];
        $this->postJson('/api/v1/payments/midtrans/notification', [
            'order_id' => $orderId, 'status_code' => '200', 'gross_amount' => '35000.00', 'transaction_status' => 'settlement',
            'transaction_id' => 'midtrans-transaction-123', 'fraud_status' => 'accept',
            'signature_key' => hash('sha512', $orderId.'20035000.00sandbox-server-key'),
        ])->assertOk();

        $this->assertSame('PAID', $paid[0]['status']);
        $this->assertSame('E_WALLET', $paid[0]['method']);
        $this->assertSame('MIDTRANS', $paid[0]['gateway']);
        $this->assertSame('TAKEAWAY', $paid[0]['channel']);
        $this->assertSame($this->shift, $paid[0]['shiftId']);
        $this->assertSame('CLOSED', $this->sessionDoc($id)['status']);
        $this->as($this->cashier)->getJson('/api/v1/shifts/current')->assertOk()
            ->assertJsonPath('data.sales.E_WALLET', 35000)->assertJsonPath('data.sales.CASH', 0)
            ->assertJsonPath('data.paymentCount', 1)->assertJsonPath('data.expectedCash', 50000);
        $stats = $this->app->make(DailyStatsRepository::class)->find(now()->format('Y-m-d'));
        $this->assertSame(35000, $stats['totalSales']);
        $this->assertSame(1, $stats['paidSessions']);
    }

    public function test_unsigned_notification_settles_cashier_payment_after_checking_midtrans(): void
    {
        $menu = $this->menu();
        $midtrans = $this->fakeMidtrans();
        $this->openShift();
        $id = $this->takeaway($menu['id'])['session']['id'];
        $this->payment($id)->assertOk();
        $notification = [
            'order_id' => $this->attempts($id)[0]['providerOrderId'], 'status_code' => '200', 'gross_amount' => '35000.00',
            'transaction_status' => 'settlement', 'signature_key' => 'kunci-lain',
        ];

        $midtrans->status = 'pending';
        $this->postJson('/api/v1/payments/midtrans/notification', $notification)->assertOk();
        $this->assertSame('BILL_REQUESTED', $this->sessionDoc($id)['status']);

        $midtrans->status = 'settlement';
        $this->postJson('/api/v1/payments/midtrans/notification', $notification)->assertOk();
        $this->assertSame('CLOSED', $this->sessionDoc($id)['status']);
        $this->assertSame('PAID', $this->attempts($id)[0]['status']);
        $this->as($this->cashier)->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('data.sales.E_WALLET', 35000);
    }

    public function test_dine_in_cash_bill_can_go_online_and_back_to_cash(): void
    {
        $menu = $this->menu();
        $midtrans = $this->fakeMidtrans();
        $this->openShift();
        $session = $this->dineIn($menu['id'], 'CASH');
        $id = $session['sessionId'];

        $link = $this->payment($id)->assertOk()->json('data.redirectUrl');
        // Pelanggan melihat & memakai transaksi yang sama dari halaman tagihannya.
        $this->as($session['customerToken'])->getJson('/api/v1/sessions/current')->assertOk()->assertJsonPath('data.paymentMethod', 'E_WALLET');
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/payment')->assertOk()->assertJsonPath('data.redirectUrl', $link);

        // Belum memilih metode: halaman Snap dimatikan, metode kembali ke tunai.
        $this->payment($id, '/cancel')->assertOk()->assertJsonPath('data.status', 'FAILED');
        $this->assertSame(['/snap/v1/transactions/snap-1/cancel'], $midtrans->cancelled);
        $this->assertSame('CASH', $this->sessionDoc($id)['paymentMethod']);
        $this->assertError($this->payment($id, '/cancel'), 409, 'PAYMENT_NOT_PENDING');

        // Coba lagi, metode sudah dipilih: dibatalkan lewat Core API.
        $this->payment($id)->assertOk()->assertJsonPath('data.status', 'PENDING');
        $midtrans->status = 'pending';
        $midtrans->cancelFails = true;
        $this->assertError($this->payment($id, '/cancel'), 409, 'PAYMENT_CANCEL_FAILED');
        $this->assertSame('E_WALLET', $this->sessionDoc($id)['paymentMethod']);
        $midtrans->cancelFails = false;
        $this->payment($id, '/cancel')->assertOk();
        $this->assertStringStartsWith('/v2/HC-', $midtrans->cancelled[1]);

        $this->as($this->cashier)->postJson("/api/v1/sessions/{$id}/close", ['paymentMethod' => 'CASH', 'shiftId' => $this->shift, 'expectedTotal' => 35000])
            ->assertOk()->assertJsonPath('data.payment.method', 'CASH');
        $this->as($this->cashier)->getJson('/api/v1/shifts/current')->assertOk()
            ->assertJsonPath('data.sales.CASH', 35000)->assertJsonPath('data.sales.E_WALLET', 0)->assertJsonPath('data.paymentCount', 1);
    }

    public function test_expired_or_dead_attempts_can_be_retried(): void
    {
        $menu = $this->menu();
        $midtrans = $this->fakeMidtrans();
        $this->openShift();
        $id = $this->takeaway($menu['id'])['session']['id'];

        $this->payment($id)->assertOk();
        $midtrans->status = 'expire';
        $this->payment($id, '/refresh')->assertOk()->assertJsonPath('data.status', 'FAILED');
        $this->payment($id, '/refresh')->assertOk()->assertJsonPath('data.status', 'NONE');
        $this->assertNull($this->sessionDoc($id)['paymentMethod']);

        // Halaman Snap ditinggalkan > 24 jam: Midtrans tidak pernah memberi kabar, percobaan tetap bisa diulang.
        $midtrans->status = null;
        $this->payment($id)->assertOk();
        $second = $this->sessionDoc($id)['onlinePaymentId'];
        $this->app->make(PaymentRepository::class)->update($second, ['createdAt' => CarbonImmutable::now()->subHours(25)]);
        $this->payment($id)->assertOk()->assertJsonPath('data.status', 'PENDING');
        $this->assertSame(3, $midtrans->created);

        // Proses berhenti saat membuat transaksi: ditahan sebentar, lalu boleh diganti.
        $third = $this->sessionDoc($id)['onlinePaymentId'];
        $payments = $this->app->make(PaymentRepository::class);
        $payments->update($third, ['status' => 'CREATING', 'redirectUrl' => null]);
        $this->assertError($this->payment($id), 409, 'PAYMENT_IN_PROGRESS');
        $payments->update($third, ['createdAt' => CarbonImmutable::now()->subMinute()]);
        $this->payment($id)->assertOk()->assertJsonPath('data.status', 'PENDING');
        $this->assertSame('FAILED', $payments->find($third)['status']);
        $this->payment($id, '/cancel')->assertOk();
        $this->assertNull($this->sessionDoc($id)['paymentMethod']);
    }

    public function test_guards_shift_roles_and_customer_chosen_online(): void
    {
        $menu = $this->menu();
        $this->fakeMidtrans();
        $this->cashier = $this->staff('cashier')['token'];
        $waiter = $this->staff('waiter')['token'];
        $id = $this->takeaway($menu['id'])['session']['id'];

        $this->assertError($this->payment($id), 409, 'SHIFT_REQUIRED');
        foreach (['', '/refresh', '/cancel'] as $action) {
            $this->assertError($this->as($waiter)->postJson("/api/v1/sessions/{$id}/payment{$action}"), 403, 'FORBIDDEN');
        }

        // Pilihan online pelanggan: tidak butuh shift dan tidak bisa dibatalkan kasir.
        $session = $this->dineIn($menu['id'], 'M_BANKING')['sessionId'];
        $this->payment($session)->assertOk()->assertJsonPath('data.status', 'PENDING');
        $this->assertError($this->payment($session, '/cancel'), 409, 'ONLINE_PAYMENT_REQUIRED');
        $this->assertSame('M_BANKING', $this->attempts($session)[0]['method']);

        // Pelanggan yang memilih tunai tetap tidak bisa memulai Midtrans sendiri.
        $cash = $this->dineInAt(6, $menu['id']);
        $this->assertError($this->as($cash)->postJson('/api/v1/sessions/current/payment'), 409, 'INVALID_TRANSITION');
    }

    private function dineInAt(int $table, string $menuId): string
    {
        $token = $this->openSession($this->table($table))['customerToken'];
        $this->as($token)->postJson('/api/v1/orders', ['items' => [['menuId' => $menuId, 'quantity' => 1]]])->assertCreated();
        $this->as($token)->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'CASH'])->assertOk();

        return $token;
    }
}
