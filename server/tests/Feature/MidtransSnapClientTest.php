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
}
