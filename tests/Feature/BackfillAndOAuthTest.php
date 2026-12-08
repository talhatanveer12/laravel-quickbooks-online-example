<?php

namespace Tests\Feature;

use App\Jobs\PushInvoiceToQuickBooks;
use App\Models\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BackfillAndOAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_queues_only_invoices_not_yet_in_quickbooks(): void
    {
        Queue::fake();

        $account = Account::create(['name' => 'Test Co']);
        $other = Account::create(['name' => 'Other Co']);
        $customer = $account->customers()->create(['name' => 'Ada']);
        $otherCustomer = $other->customers()->create(['name' => 'Ben']);

        $account->invoices()->create(['customer_id' => $customer->id, 'number' => 1]);
        $account->invoices()->create(['customer_id' => $customer->id, 'number' => 2]);
        $account->invoices()->create(['customer_id' => $customer->id, 'number' => 3, 'qb_invoice_id' => '9']);
        $other->invoices()->create(['customer_id' => $otherCustomer->id, 'number' => 1]);

        $this->artisan('quickbooks:backfill', ['account' => $account->id])
            ->expectsOutput('Queued 2 invoice(s) for QuickBooks.')
            ->assertSuccessful();

        Queue::assertPushed(PushInvoiceToQuickBooks::class, 2);
    }

    public function test_the_oauth_callback_rejects_a_state_it_did_not_issue(): void
    {
        Account::create(['name' => 'Test Co']);

        $this->withSession(['quickbooks_oauth_state' => 'expected-state'])
            ->get('/quickbooks/callback?code=abc&realmId=123&state=forged-state')
            ->assertForbidden();

        $this->assertNull(Account::first()->qb_realm_id);
    }

    public function test_the_dashboard_lists_invoices(): void
    {
        $this->seed();

        $this->get('/')->assertOk()->assertSee('Demo Stables Ltd')->assertSee('1001')->assertSee('Connect to QuickBooks');
    }
}
