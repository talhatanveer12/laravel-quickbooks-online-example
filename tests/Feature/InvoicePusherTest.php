<?php

namespace Tests\Feature;

use App\Exceptions\QuickBooksException;
use App\Models\Account;
use App\Models\LocalInvoice;
use App\Services\QuickBooks\InvoicePusher;
use App\Services\QuickBooks\QuickBooksConnector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use QuickBooksOnline\API\Data\IPPCustomer;
use QuickBooksOnline\API\Data\IPPInvoice;
use QuickBooksOnline\API\DataService\DataService;
use Tests\TestCase;

class InvoicePusherTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(array $attributes = []): LocalInvoice
    {
        $account = Account::create(['name' => 'Test Co', 'qb_realm_id' => '123', 'qb_refresh_token' => encrypt('r')]);
        $customer = $account->customers()->create(['name' => 'Ada Rider']);
        $invoice = $account->invoices()->create(['customer_id' => $customer->id, 'number' => 1001] + $attributes);
        $invoice->items()->create(['description' => 'Livery', 'quantity' => 2, 'unit_price' => 100, 'qb_item_id' => '1']);

        return $invoice;
    }

    public function test_an_invoice_already_in_quickbooks_is_never_pushed_again(): void
    {
        $connector = Mockery::mock(QuickBooksConnector::class);
        $connector->shouldNotReceive('forAccount');
        $this->app->instance(QuickBooksConnector::class, $connector);

        app(InvoicePusher::class)->push($this->invoice(['qb_invoice_id' => '555']));

        $this->addToAssertionCount(1); // Mockery verifies forAccount() was never called
    }

    public function test_it_creates_the_customer_and_invoice_then_stores_both_ids(): void
    {
        $invoice = $this->invoice();

        $dataService = Mockery::mock(DataService::class);
        $dataService->shouldReceive('Query')->once()->andReturn(null); // customer not in QuickBooks yet
        $sent = [];
        $dataService->shouldReceive('Add')->twice()->andReturnUsing(function ($entity) use (&$sent) {
            $sent[] = $entity;

            return match (true) {
                $entity instanceof IPPCustomer => (object) ['Id' => '58'],
                $entity instanceof IPPInvoice => (object) ['Id' => '146'],
            };
        });

        $connector = Mockery::mock(QuickBooksConnector::class);
        $connector->shouldReceive('forAccount')->once()->andReturn($dataService);
        $this->app->instance(QuickBooksConnector::class, $connector);

        app(InvoicePusher::class)->push($invoice);

        [$qbCustomer, $qbInvoice] = $sent;
        $this->assertSame('Ada Rider', $qbCustomer->DisplayName);
        $this->assertSame('1001', $qbInvoice->DocNumber);
        $this->assertSame('58', (string) ($qbInvoice->CustomerRef->value ?? $qbInvoice->CustomerRef));
        $this->assertEquals(200, $qbInvoice->Line[0]->Amount);

        $this->assertSame('146', $invoice->fresh()->qb_invoice_id);
        $this->assertSame('58', $invoice->customer->fresh()->qb_customer_id);
    }

    public function test_a_failed_push_throws_and_leaves_the_invoice_unsynced_for_a_retry(): void
    {
        $invoice = $this->invoice();
        $invoice->customer->update(['qb_customer_id' => '58']);

        $error = Mockery::mock();
        $error->shouldReceive('getResponseBody')->andReturn('ValidationFault');

        $dataService = Mockery::mock(DataService::class);
        $dataService->shouldReceive('Add')->once()->andReturn(null);
        $dataService->shouldReceive('getLastError')->andReturn($error);

        $connector = Mockery::mock(QuickBooksConnector::class);
        $connector->shouldReceive('forAccount')->andReturn($dataService);
        $this->app->instance(QuickBooksConnector::class, $connector);

        try {
            app(InvoicePusher::class)->push($invoice);
            $this->fail('Expected a QuickBooksException.');
        } catch (QuickBooksException $e) {
            $this->assertSame('ValidationFault', $e->getMessage());
        }

        $this->assertNull($invoice->fresh()->qb_invoice_id);
    }
}
