<?php

use App\Jobs\PushInvoiceToQuickBooks;
use App\Models\LocalInvoice;
use Illuminate\Support\Facades\Artisan;

/*
 * Queue every invoice that isn't in QuickBooks yet. Safe to run repeatedly:
 * the push skips anything that already has a QuickBooks id.
 */
Artisan::command('quickbooks:backfill {account}', function (int $account) {
    $queued = 0;

    LocalInvoice::query()
        ->where('account_id', $account)
        ->whereNull('qb_invoice_id')
        ->chunkById(50, function ($invoices) use (&$queued) {
            foreach ($invoices as $invoice) {
                PushInvoiceToQuickBooks::dispatch($invoice);
                $queued++;
            }
        });

    $this->info("Queued {$queued} invoice(s) for QuickBooks.");
})->purpose('Push every unsynced invoice for an account to QuickBooks');
