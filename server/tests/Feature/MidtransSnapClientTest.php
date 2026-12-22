<?php

namespace Tests\Feature;

use App\Services\MidtransSnapClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransSnapClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.midtrans.server_key', 'sandbox-server-key');
        config()->set('services.midtrans.is_production', false);
        Http::fake(['*snap/v1/transactions' => Http::response([
            'token' => 'snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test-token',
        ], 201)]);
    }

    public function test_sends_override_notification_header_when_configured(): void
    {
        $url = 'https://example.test/api/v1/payments/midtrans/notification';
        config()->set('services.midtrans.notification_url', $url);

        app(MidtransSnapClient::class)->createTransaction('HC-1', 35000);

        Http::assertSent(fn (Request $request) => $request->header('X-Override-Notification') === [$url]);
    }

    public function test_omits_override_notification_header_when_not_configured(): void
    {
        config()->set('services.midtrans.notification_url', null);

        app(MidtransSnapClient::class)->createTransaction('HC-1', 35000);

        Http::assertSent(fn (Request $request) => ! $request->hasHeader('X-Override-Notification'));
    }

    public function test_return_urls_point_to_customer_app_for_finished_and_failed_payments(): void
    {
        config()->set('honeycake.customer_app_url', 'https://order.test');

        app(MidtransSnapClient::class)->createTransaction('HC-1', 35000);

        Http::assertSent(fn (Request $request) => $request['callbacks'] === [
            'finish' => 'https://order.test/bill?payment=return',
            'error' => 'https://order.test/bill?payment=return&result=failed',
        ]);
    }

    public function test_cancel_requests_have_no_body(): void
    {
        Http::fake(['*/cancel' => Http::response(['status_code' => '200'])]);
        $midtrans = app(MidtransSnapClient::class);

        $this->assertTrue($midtrans->cancelTransaction('HC-1'));
        $this->assertTrue($midtrans->cancelSnapToken('snap-token'));

        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $request) => $request->body() !== '');
    }
}
