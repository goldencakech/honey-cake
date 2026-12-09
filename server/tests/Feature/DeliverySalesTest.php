<?php

namespace Tests\Feature;

class DeliverySalesTest extends FeatureTestCase
{
    public function test_import_reports_net_by_provider_and_rejects_conflicting_replays(): void
    {
        $admin = $this->staff()['token'];
        $cashier = $this->staff('cashier')['token'];
        $path = '/api/v1/reports/delivery/import';
        $csv = "order_id,date,gross,deductions\nTEST-01,2026-11-30,30000,4500\n";
        $input = ['provider' => 'GOFOOD', 'csv' => $csv];

        $this->assertError($this->as($cashier)->postJson($path, $input), 403, 'FORBIDDEN');
        $this->as($admin)->postJson($path, $input)->assertOk()->assertJsonPath('data.added', 1);
        $this->as($admin)->postJson($path, $input)->assertOk()->assertJsonPath('data.duplicates', 1);
        $this->as($admin)->postJson($path, ['provider' => 'GRABFOOD', 'csv' => $csv])->assertOk()->assertJsonPath('data.added', 1);
        $different = $input;
        $different['csv'] = "order_id,date,gross,deductions\nNEW-01,2026-11-30,15000,0\ntest-01,2026-11-30,30000,5000\n";
        $this->assertError($this->as($admin)->postJson($path, $different), 409, 'DELIVERY_SALE_CONFLICT');
        $different['csv'] = "order_id,date,gross,deductions\nTEST-02,2026-11-30,30000,45000\n";
        $this->as($admin)->postJson($path, $different)->assertUnprocessable();

        $this->as($admin)->getJson('/api/v1/reports/daily?date=2026-11-30')->assertOk()
            ->assertJsonPath('data.totalSales', 0)
            ->assertJsonPath('data.delivery.byProvider.GOFOOD.net', 25500)
            ->assertJsonPath('data.delivery.byProvider.GRABFOOD.net', 25500)
            ->assertJsonCount(2, 'data.delivery.sales');
    }
}
