<?php

namespace Tests\Feature;

use App\Repositories\SessionRepository;
use App\Repositories\TableRepository;

class SessionTest extends FeatureTestCase
{
    /** TC-SES-01 */
    public function test_cannot_create_second_session_for_same_table(): void
    {
        $waiter = $this->staff('waiter')['token'];
        $table = $this->table();

        $this->as($waiter)->postJson("/api/v1/tables/{$table['id']}/sessions")
            ->assertCreated()
            ->assertJsonPath('data.session.status', 'ACTIVE')
            ->assertJsonMissingPath('data.session.tokenHash');

        $this->assertError($this->as($waiter)->postJson("/api/v1/tables/{$table['id']}/sessions"), 409, 'SESSION_ALREADY_ACTIVE');
    }

    /** TC-SES-02 */
    public function test_exchange_valid_wrong_and_expired_qr_token(): void
    {
        $session = $this->openSession();

        $this->as($session['customerToken'])->getJson('/api/v1/sessions/current')
            ->assertOk()
            ->assertJsonPath('data.tableNumber', 5)
            ->assertJsonPath('data.status', 'ACTIVE');

        $this->assertError(
            $this->flushHeaders()->postJson('/api/v1/sessions/enter', ['token' => str_repeat('x', 43)]),
            401,
            'INVALID_TOKEN',
        );

        $this->app->make(SessionRepository::class)->update($session['sessionId'], ['expiresAt' => now()->subMinute()]);

        $this->assertError($this->postJson('/api/v1/sessions/enter', ['token' => $session['qrToken']]), 410, 'SESSION_EXPIRED');
        $this->assertNull($this->app->make(TableRepository::class)->find($session['table']['id'])['currentSessionId']);
    }

    public function test_qr_token_stored_only_as_sha256_hash(): void
    {
        $session = $this->openSession();
        $stored = $this->app->make(SessionRepository::class)->find($session['sessionId']);

        $this->assertSame(hash('sha256', $session['qrToken']), $stored['tokenHash']);
        $this->assertNotContains($session['qrToken'], $stored);
    }

    public function test_extend_reopen_and_force_close(): void
    {
        $menu = $this->menu();
        $session = $this->openSession();
        $waiter = $this->staff('waiter')['token'];
        $cashier = $this->staff('cashier')['token'];
        $admin = $this->staff('admin')['token'];

        $before = $this->app->make(SessionRepository::class)->find($session['sessionId'])['expiresAt'];
        $this->as($waiter)->postJson("/api/v1/sessions/{$session['sessionId']}/extend", ['hours' => 1])->assertOk();
        $after = $this->app->make(SessionRepository::class)->find($session['sessionId'])['expiresAt'];
        $this->assertEquals(3600, $after->getTimestamp() - $before->getTimestamp());

        // Reopen hanya dari BILL_REQUESTED
        $this->assertError($this->as($cashier)->postJson("/api/v1/sessions/{$session['sessionId']}/reopen"), 409, 'INVALID_TRANSITION');

        $this->as($session['customerToken'])->postJson('/api/v1/orders', ['items' => [['menuId' => $menu['id'], 'quantity' => 1]]])->assertCreated();
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'CASH'])
            ->assertOk()->assertJsonPath('data.status', 'BILL_REQUESTED');

        $this->as($cashier)->postJson("/api/v1/sessions/{$session['sessionId']}/reopen")->assertOk()->assertJsonPath('data.status', 'ACTIVE');

        $this->as($admin)->postJson("/api/v1/sessions/{$session['sessionId']}/force-close")->assertOk()->assertJsonPath('data.status', 'CLOSED');
        // Tutup paksa admin dibedakan dari sesi lunas agar pelanggan mendapat pesan yang tepat.
        $this->assertError($this->as($session['customerToken'])->getJson('/api/v1/sessions/current'), 410, 'SESSION_FORCE_CLOSED');
    }

    public function test_rotate_token_during_bill_request_lets_customer_return_without_ordering(): void
    {
        $menu = $this->menu();
        $session = $this->openSession();
        $waiter = $this->staff('waiter')['token'];
        $items = ['items' => [['menuId' => $menu['id'], 'quantity' => 1]]];

        $this->as($session['customerToken'])->postJson('/api/v1/orders', $items)->assertCreated();
        $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'CASH'])->assertOk();

        $rotated = $this->as($waiter)->postJson("/api/v1/sessions/{$session['sessionId']}/rotate-token")
            ->assertOk()
            ->assertJsonPath('data.session.status', 'BILL_REQUESTED');
        $newToken = $rotated->json('data.token');
        $this->assertNotSame($session['qrToken'], $newToken);

        // QR lama tidak berlaku, QR baru membawa pelanggan kembali ke sesi yang sama
        $this->assertError($this->flushHeaders()->postJson('/api/v1/sessions/enter', ['token' => $session['qrToken']]), 401, 'INVALID_TOKEN');
        $entered = $this->flushHeaders()->postJson('/api/v1/sessions/enter', ['token' => $newToken])
            ->assertOk()
            ->assertJsonPath('data.session.id', $session['sessionId'])
            ->assertJsonPath('data.session.status', 'BILL_REQUESTED');

        // Pemesanan tetap terkunci setelah masuk lagi
        $this->assertError($this->as($entered->json('data.accessToken'))->postJson('/api/v1/orders', $items), 403, 'SESSION_LOCKED');
    }

    public function test_rotate_token_rejected_after_session_closed(): void
    {
        $session = $this->openSession();
        $admin = $this->staff('admin')['token'];
        $this->as($admin)->postJson("/api/v1/sessions/{$session['sessionId']}/force-close")->assertOk();

        $this->assertError($this->as($admin)->postJson("/api/v1/sessions/{$session['sessionId']}/rotate-token"), 409, 'INVALID_TRANSITION');
    }

    public function test_bill_request_requires_an_order_and_valid_method(): void
    {
        $session = $this->openSession();

        $this->assertError(
            $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'BITCOIN']),
            422,
            'VALIDATION_ERROR',
        );
        $this->assertError(
            $this->as($session['customerToken'])->postJson('/api/v1/sessions/current/bill-request', ['paymentMethod' => 'CASH']),
            422,
            'VALIDATION_ERROR',
        );
    }

    public function test_expire_command_marks_overdue_sessions(): void
    {
        $session = $this->openSession();
        $this->app->make(SessionRepository::class)->update($session['sessionId'], ['expiresAt' => now()->subMinute()]);

        $this->artisan('sessions:expire')->assertSuccessful();

        $this->assertSame('EXPIRED', $this->app->make(SessionRepository::class)->find($session['sessionId'])['status']);
    }
}
