<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\LocalInvoice;
use App\Services\QuickBooks\PaymentSync;
use App\Services\QuickBooks\QuickBooksConnector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use QuickBooksOnline\API\DataService\DataService;
use Tests\TestCase;

class PaymentSyncTest extends TestCase
{
    use RefreshDatabase;

    private function setUpInvoice(): LocalInvoice
    {
        $account = Account::create(['name' => 'Test Co', 'qb_realm_id' => '123', 'qb_refresh_token' => encrypt('r')]);
        $customer = $account->customers()->create(['name' => 'Ada Rider']);

        return $account->invoices()->create(['customer_id' => $customer->id, 'number' => 1001, 'qb_invoice_id' => '146']);
    }

    private function fakeQuickBooks(float $balance): void
    {
        // One payment line linked to invoice 146 — the SDK returns a single object, not an array.
        $payment = (object) ['Line' => (object) ['LinkedTxn' => (object) ['TxnId' => '146', 'TxnType' => 'Invoice']]];

        $dataService = Mockery::mock(DataService::class);
        $dataService->shouldReceive('FindById')->with('Payment', '42')->andReturn($payment);
        $dataService->shouldReceive('FindById')->with('Invoice', '146')->andReturn((object) ['Id' => '146', 'Balance' => $balance]);

        $connector = Mockery::mock(QuickBooksConnector::class);
        $connector->shouldReceive('forAccount')->andReturn($dataService);
        $this->app->instance(QuickBooksConnector::class, $connector);
    }

    public function test_a_fully_paid_invoice_is_marked_paid(): void
    {
        $invoice = $this->setUpInvoice();
        $this->fakeQuickBooks(balance: 0);

        $this->assertSame(1, app(PaymentSync::class)->sync('123', '42'));
        $this->assertNotNull($invoice->fresh()->paid_at);
    }

    public function test_a_partly_paid_invoice_stays_unpaid(): void
    {
        $invoice = $this->setUpInvoice();
        $this->fakeQuickBooks(balance: 50);

        $this->assertSame(0, app(PaymentSync::class)->sync('123', '42'));
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_an_unknown_company_is_ignored(): void
    {
        $this->assertSame(0, app(PaymentSync::class)->sync('999', '42'));
    }
}
